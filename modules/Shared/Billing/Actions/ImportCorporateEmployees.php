<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\CorporateEmployeeData;
use Modules\Shared\Billing\Data\ImportCorporateEmployeesData;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;
use Modules\Shared\Billing\Models\CorporateEmployee;
use Modules\Shared\Billing\Services\CorporateEmployeeAttributes;
use Modules\Shared\Billing\Services\CorporateEmployeeSheet;

/**
 * Adds a company's employees from a filled template (`CorporateEmployeeSheet`), all or none: every row must pass the
 * employee form's rules, name one of the company's active exam groups and carry an employee ID that is new to the
 * company and to the sheet. Otherwise nothing is saved and each problem is reported under `rows.{row number}.{field}`.
 * Only new employees are added; an existing one is edited on its own. Each added employee is audited as imported.
 *
 * A resubmitted sheet finds its employee IDs taken and adds nothing.
 */
final class ImportCorporateEmployees
{
    /** At most this many problems are reported at once. */
    private const int MAX_ERRORS = 200;

    public function __construct(
        private readonly CorporateEmployeeSheet $sheet,
        private readonly CorporateEmployeeAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return int how many employees were added
     *
     * @throws ValidationException
     */
    public function handle(User $actor, Corporate $corporate, ImportCorporateEmployeesData $data): int
    {
        $rows = $this->sheet->rows($data->file);
        $employees = $this->checkedRows($corporate, $rows);

        try {
            DB::transaction(function () use ($actor, $corporate, $employees): void {
                foreach ($employees as $columns) {
                    $employee = CorporateEmployee::create([
                        'corporate_id' => $corporate->id,
                        ...$columns,
                        'created_by' => $actor->id,
                    ]);

                    $this->auditLogger->record(AuditAction::CorporateEmployeesImported, $employee, newValues: $employee->only(['corporate_id', ...array_keys($columns)]));
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['file' => 'Some of these employee IDs were added meanwhile; upload the sheet again.']);
        }

        return count($employees);
    }

    /**
     * Every row's columns, or a validation error listing the rows' problems.
     *
     * @param  list<array{row: int, values: array<string, string|null>}>  $rows
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function checkedRows(Corporate $corporate, array $rows): array
    {
        $groups = CorporateCheckupGroup::query()
            ->where('corporate_id', $corporate->id)
            ->get()
            ->keyBy(fn (CorporateCheckupGroup $group): string => mb_strtolower($group->name))
            ->all();
        $takenCodes = CorporateEmployee::query()
            ->withTrashed()
            ->where('corporate_id', $corporate->id)
            ->pluck('employee_code')
            ->mapWithKeys(fn (string $code): array => [mb_strtolower($code) => true])
            ->all();

        $errors = [];
        $employees = [];
        $codesInSheet = [];

        foreach ($rows as ['row' => $row, 'values' => $values]) {
            $rowErrors = [];
            $group = $values['group'] === null ? null : ($groups[mb_strtolower($values['group'])] ?? null);

            if ($values['group'] !== null && ($group === null || ! $group->is_active)) {
                $rowErrors['group'] = $group === null
                    ? "This company has no exam group named {$values['group']}."
                    : "{$group->name} is inactive; choose an active exam group.";
            }

            $code = $values['employee_code'] === null ? null : mb_strtolower($values['employee_code']);

            if ($code !== null && isset($takenCodes[$code])) {
                $rowErrors['employee_code'] = 'Another employee of this company has this employee ID.';
            } elseif ($code !== null && isset($codesInSheet[$code])) {
                $rowErrors['employee_code'] = "Row {$codesInSheet[$code]} has the same employee ID.";
            }

            if ($code !== null) {
                $codesInSheet[$code] ??= $row;
            }

            try {
                $data = CorporateEmployeeData::validateAndCreate([
                    ...$values,
                    'age_years' => is_numeric($values['age_years']) ? (int) $values['age_years'] : $values['age_years'],
                    'corporate_checkup_group_id' => $group === null ? 0 : $group->id,
                    'is_active' => true,
                ]);
            } catch (ValidationException $exception) {
                $data = null;
                $rowErrors = [...array_map(fn (array $messages): string => $messages[0], $exception->errors()), ...$rowErrors];
            }

            if ($values['group'] === null) {
                $rowErrors['group'] = 'The exam group field is required.';
            }

            foreach ($rowErrors as $field => $message) {
                $errors["rows.{$row}.{$field}"] = "Row {$row}: {$message}";
            }

            if ($rowErrors === [] && $data !== null) {
                $employees[] = $this->attributes->values($data);
            }

            if (count($errors) >= self::MAX_ERRORS) {
                break;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(array_slice($errors, 0, self::MAX_ERRORS, true));
        }

        return $employees;
    }
}

<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Data\CorporateEmployeeData;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;
use Modules\Shared\Billing\Models\CorporateEmployee;
use Modules\Shared\Patient\Services\PatientAge;

/**
 * The columns of an employee on a company's checkup list, from its form (or an imported row):
 *
 * - the exam group is one of the company's, and active unless the employee already has it;
 * - the employee ID is free within the company (case ignored, deleted employees included);
 * - the date of birth is always kept: as given, or back-calculated from the age (`PatientAge`).
 */
final class CorporateEmployeeAttributes
{
    public function __construct(private readonly PatientAge $patientAge) {}

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function columns(Corporate $corporate, ?CorporateEmployee $employee, CorporateEmployeeData $data): array
    {
        $errors = array_filter([
            'employee_code' => $this->codeTaken($corporate, $employee, $data->employeeCode)
                ? 'Another employee of this company has this employee ID.'
                : null,
            'corporate_checkup_group_id' => $this->groupError($corporate, $employee, $data->corporateCheckupGroupId),
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $this->values($data);
    }

    /**
     * The columns as the form gives them, without the checks against other records (an import makes those for all its
     * rows at once).
     *
     * @return array<string, mixed>
     */
    public function values(CorporateEmployeeData $data): array
    {
        $age = $this->patientAge->resolve($data->dateOfBirth, $data->ageYears, null, null);

        return [
            'corporate_checkup_group_id' => $data->corporateCheckupGroupId,
            'employee_code' => trim($data->employeeCode),
            'name' => trim($data->name),
            'phone' => $data->phone,
            'gender' => $data->gender,
            'age_years' => $age['age_years'],
            'date_of_birth' => $age['date_of_birth'],
            'designation' => trim($data->designation),
            'blood_group' => $data->bloodGroup,
            'national_id' => $data->nationalId === null ? null : trim($data->nationalId),
            'is_active' => $data->isActive,
        ];
    }

    private function codeTaken(Corporate $corporate, ?CorporateEmployee $employee, string $code): bool
    {
        return CorporateEmployee::query()
            ->withTrashed()
            ->where('corporate_id', $corporate->id)
            ->whereRaw('lower(employee_code) = ?', [mb_strtolower(trim($code))])
            ->when($employee !== null, fn ($query) => $query->whereKeyNot($employee->id))
            ->exists();
    }

    private function groupError(Corporate $corporate, ?CorporateEmployee $employee, int $groupId): ?string
    {
        $group = CorporateCheckupGroup::query()->where('corporate_id', $corporate->id)->find($groupId);

        if ($group === null) {
            return 'Choose one of this company\'s exam groups.';
        }

        $keepsGroup = $employee !== null && $employee->corporate_checkup_group_id === $group->id;

        return $group->is_active || $keepsGroup ? null : "{$group->name} is inactive; choose an active exam group.";
    }
}

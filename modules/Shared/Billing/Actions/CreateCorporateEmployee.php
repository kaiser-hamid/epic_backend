<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\CorporateEmployeeData;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateEmployee;
use Modules\Shared\Billing\Queries\ShowCorporateEmployee;
use Modules\Shared\Billing\Services\CorporateEmployeeAttributes;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Adds an employee to a company's checkup list with the exam group they get (`CorporateEmployeeAttributes`). They can
 * be billed on Corp. Pre-health Entry straight away while active. Each Add form carries an idempotency key (kept on
 * the employee): a resubmission returns the employee already saved.
 */
final class CreateCorporateEmployee
{
    public function __construct(
        private readonly CorporateEmployeeAttributes $attributes,
        private readonly AuditLogger $auditLogger,
        private readonly IdempotencyGuard $idempotency,
        private readonly ShowCorporateEmployee $showEmployee,
    ) {}

    /**
     * @throws ValidationException
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, Corporate $corporate, CorporateEmployeeData $data): CorporateEmployee
    {
        $idempotencyKey = $data->idempotencyKey
            ?? throw ValidationException::withMessages(['idempotency_key' => 'The form has no idempotency key; reload it.']);

        return $this->idempotency->once(
            'sh.corporate_employee.create',
            $actor->id,
            $idempotencyKey,
            ['corporate_id' => $corporate->id, ...Arr::except($data->toArray(), 'idempotency_key')],
            fn (): CorporateEmployee => $this->showEmployee->get($this->create($actor, $corporate, $data, $idempotencyKey)),
        );
    }

    /**
     * @throws ValidationException
     */
    private function create(User $actor, Corporate $corporate, CorporateEmployeeData $data, string $idempotencyKey): CorporateEmployee
    {
        $saved = CorporateEmployee::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($saved !== null) {
            return $saved;
        }

        $columns = $this->attributes->columns($corporate, null, $data);

        try {
            return DB::transaction(function () use ($actor, $corporate, $columns, $idempotencyKey): CorporateEmployee {
                $employee = CorporateEmployee::create([
                    'corporate_id' => $corporate->id,
                    ...$columns,
                    'idempotency_key' => $idempotencyKey,
                    'created_by' => $actor->id,
                ]);

                $this->auditLogger->record(AuditAction::CorporateEmployeeCreated, $employee, newValues: $employee->only(['corporate_id', ...array_keys($columns)]));

                return $employee;
            });
        } catch (UniqueConstraintViolationException) {
            return CorporateEmployee::query()->where('idempotency_key', $idempotencyKey)->first()
                ?? throw ValidationException::withMessages(['employee_code' => 'Another employee of this company has this employee ID.']);
        }
    }
}

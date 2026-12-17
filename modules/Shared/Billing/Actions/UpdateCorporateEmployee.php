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
use Modules\Shared\Billing\Exceptions\CorporateEmployeeLocked;
use Modules\Shared\Billing\Models\CorporateEmployee;
use Modules\Shared\Billing\Queries\ShowCorporateEmployee;
use Modules\Shared\Billing\Services\CorporateEmployeeAttributes;

/**
 * Edits an employee on a company's checkup list, their exam group and status included. An employee with a live
 * checkup bill is locked (`CORPORATE_EMPLOYEE_LOCKED`) until that bill is cancelled. When their personal details change,
 * the patient their last bill registered is let go, so their next bill registers them as they are now.
 */
final class UpdateCorporateEmployee
{
    /** The columns a checkup bill copies onto the patient. */
    private const array PATIENT_COLUMNS = ['name', 'phone', 'gender', 'date_of_birth', 'blood_group', 'national_id'];

    public function __construct(
        private readonly CorporateEmployeeAttributes $attributes,
        private readonly AuditLogger $auditLogger,
        private readonly ShowCorporateEmployee $showEmployee,
    ) {}

    /**
     * @throws ValidationException
     * @throws CorporateEmployeeLocked
     */
    public function handle(User $actor, CorporateEmployee $employee, CorporateEmployeeData $data): CorporateEmployee
    {
        try {
            DB::transaction(function () use ($actor, $employee, $data): void {
                $employee = CorporateEmployee::query()->lockForUpdate()->findOrFail($employee->id);

                if ($employee->isBilled()) {
                    throw new CorporateEmployeeLocked;
                }

                $employee->fill($this->attributes->columns($employee->corporate, $employee, $data));

                if ($employee->isDirty(self::PATIENT_COLUMNS)) {
                    $employee->patient_id = null;
                }

                $changes = $employee->getDirty();

                if ($changes === []) {
                    return;
                }

                $original = Arr::only($employee->getOriginal(), array_keys($changes));
                $employee->updated_by = $actor->id;
                $employee->save();

                $this->auditLogger->record(AuditAction::CorporateEmployeeUpdated, $employee, $original, $employee->only(array_keys($changes)));
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['employee_code' => 'Another employee of this company has this employee ID.']);
        }

        return $this->showEmployee->get($employee);
    }
}

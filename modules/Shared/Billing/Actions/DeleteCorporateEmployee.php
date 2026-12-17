<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Billing\Exceptions\CorporateEmployeeLocked;
use Modules\Shared\Billing\Models\CorporateEmployee;

/**
 * Takes an employee off a company's checkup list (soft delete; their employee ID stays taken), e.g. one added by
 * mistake. An employee with a live checkup bill is locked (`CORPORATE_EMPLOYEE_LOCKED`); one who left the company
 * after their checkup is deactivated instead.
 */
final class DeleteCorporateEmployee
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @throws CorporateEmployeeLocked
     */
    public function handle(CorporateEmployee $employee): void
    {
        DB::transaction(function () use ($employee): void {
            $employee = CorporateEmployee::query()->lockForUpdate()->findOrFail($employee->id);

            if ($employee->isBilled()) {
                throw new CorporateEmployeeLocked;
            }

            $employee->delete();

            $this->auditLogger->record(AuditAction::CorporateEmployeeDeleted, $employee, $employee->only(['corporate_id', 'employee_code', 'name']));
        });
    }
}

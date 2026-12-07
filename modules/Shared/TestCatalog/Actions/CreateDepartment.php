<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\DepartmentData;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Services\DepartmentAttributes;

/**
 * Adds a department to the test catalog (Diagnostic System > Configuration > Departments). Test items can be put
 * under it while it is active.
 */
final class CreateDepartment
{
    public function __construct(
        private readonly DepartmentAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(DepartmentData $data): Department
    {
        return DB::transaction(function () use ($data): Department {
            $department = new Department;
            $this->attributes->fill($department, $data);
            $department->save();

            $this->auditLogger->record(AuditAction::DepartmentCreated, $department, newValues: $department->getAttributes());

            return $department->loadCount('testItems');
        });
    }
}

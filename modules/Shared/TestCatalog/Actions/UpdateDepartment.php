<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\DepartmentData;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\DepartmentAttributes;

/**
 * Edits a department, its status included: a deactivated department can no longer be picked for a test item (its
 * items stay billable until they are deactivated themselves). A new name is copied to its test items'
 * `department_name`. The code never changes; see `DepartmentAttributes` for test type and kind.
 */
final class UpdateDepartment
{
    public function __construct(
        private readonly DepartmentAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Department $department, DepartmentData $data): Department
    {
        return DB::transaction(function () use ($department, $data): Department {
            $this->attributes->fill($department, $data);
            $changes = $department->getDirty();

            if ($changes !== []) {
                $original = Arr::only($department->getOriginal(), array_keys($changes));
                $department->save();

                if (array_key_exists('name', $changes)) {
                    TestItem::withTrashed()->where('department_id', $department->id)->update(['department_name' => $department->name]);
                }

                $this->auditLogger->record(AuditAction::DepartmentUpdated, $department, $original, $department->only(array_keys($changes)));
            }

            return $department->loadCount('testItems');
        });
    }
}

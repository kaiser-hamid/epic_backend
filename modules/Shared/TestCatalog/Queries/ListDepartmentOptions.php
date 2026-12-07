<?php

namespace Modules\Shared\TestCatalog\Queries;

use Illuminate\Database\Eloquent\Collection;
use Modules\Shared\TestCatalog\Models\Department;

/**
 * The departments a test item can be put under, for the test item form: active ones, by name.
 */
final class ListDepartmentOptions
{
    /**
     * @return Collection<int, Department>
     */
    public function get(): Collection
    {
        return Department::query()->where('is_active', true)->orderBy('name')->get();
    }
}

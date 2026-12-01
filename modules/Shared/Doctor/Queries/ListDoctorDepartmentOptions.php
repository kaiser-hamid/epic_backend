<?php

namespace Modules\Shared\Doctor\Queries;

use Illuminate\Database\Eloquent\Collection;
use Modules\Shared\Doctor\Models\DoctorDepartment;

/**
 * Active doctor departments for the department picker of the add-doctor form, by title.
 */
final class ListDoctorDepartmentOptions
{
    /**
     * @return Collection<int, DoctorDepartment>
     */
    public function get(): Collection
    {
        return DoctorDepartment::query()->active()->orderBy('title')->get(['id', 'code', 'title', 'numbering_code']);
    }
}

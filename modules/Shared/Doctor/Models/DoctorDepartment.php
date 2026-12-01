<?php

namespace Modules\Shared\Doctor\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Doctor\Database\Factories\DoctorDepartmentFactory;

/**
 * A department (specialty) of referring doctors. Its `numbering_code` (two letters) goes into the codes of its
 * doctors, e.g. `DMD00001`.
 */
#[Table('sh_doctor_departments')]
#[Fillable(['code', 'title', 'numbering_code', 'is_active'])]
#[UseFactory(DoctorDepartmentFactory::class)]
final class DoctorDepartment extends Model
{
    /** @use HasFactory<DoctorDepartmentFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    protected function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @return HasMany<Doctor, $this>
     */
    public function doctors(): HasMany
    {
        return $this->hasMany(Doctor::class, 'department_id');
    }
}

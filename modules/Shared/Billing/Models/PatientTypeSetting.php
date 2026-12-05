<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Billing\Enums\PatientType;

/**
 * Whether a patient type is offered on the bill and its place in the dropdown (`code` is the `PatientType` value).
 * One row per type, inserted by the table's migration.
 */
#[Table('sh_patient_types')]
#[Fillable(['code', 'sort_order', 'is_active'])]
final class PatientTypeSetting extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'code' => PatientType::class,
            'is_active' => 'boolean',
        ];
    }

    public static function isActive(PatientType $patientType): bool
    {
        return self::query()->where('code', $patientType)->where('is_active', true)->exists();
    }
}

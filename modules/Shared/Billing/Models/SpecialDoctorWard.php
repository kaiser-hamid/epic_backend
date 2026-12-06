<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Database\Factories\SpecialDoctorWardFactory;
use Modules\Shared\Billing\Enums\SpecialDoctorWardKind;
use Modules\Shared\Billing\Models\Concerns\IsDiscountReference;

/**
 * A special doctor or a medical ward (`kind`): the discount reference of the Special Doctor & Ward policy (morph alias
 * `sh.special_doctor_ward`). Kept by the marketing team under Config > Marketing.
 *
 * @property SpecialDoctorWardKind $kind
 */
#[Table('sh_special_doctor_wards')]
#[Fillable(['kind', 'code', 'name', 'address', 'phone', 'is_active'])]
#[UseFactory(SpecialDoctorWardFactory::class)]
final class SpecialDoctorWard extends Model
{
    /** @use HasFactory<SpecialDoctorWardFactory> */
    use HasFactory, IsDiscountReference, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => SpecialDoctorWardKind::class,
        ];
    }
}

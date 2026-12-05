<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Database\Factories\SpecialDoctorWardFactory;
use Modules\Shared\Billing\Enums\SpecialDoctorWardKind;

/**
 * A special doctor or a medical ward (`kind`): the discount reference of the Special Doctor & Ward policy (morph alias
 * `sh.special_doctor_ward`). Kept by the marketing team.
 */
#[Table('sh_special_doctor_wards')]
#[Fillable(['kind', 'code', 'name', 'remark', 'is_active'])]
#[UseFactory(SpecialDoctorWardFactory::class)]
final class SpecialDoctorWard extends Model
{
    /** @use HasFactory<SpecialDoctorWardFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => SpecialDoctorWardKind::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * The bills whose discount was given for this doctor or ward.
     *
     * @return MorphMany<Billing, $this>
     */
    public function discountedBills(): MorphMany
    {
        return $this->morphMany(Billing::class, 'discount_reference');
    }
}

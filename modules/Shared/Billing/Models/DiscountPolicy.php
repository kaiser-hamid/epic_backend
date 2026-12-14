<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Data\DiscountRates;
use Modules\Shared\Billing\Database\Factories\DiscountPolicyFactory;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Enums\PatientType;

/**
 * A row of the discount table ("EHCL Employee & Family"): the patient type it is offered under and one rate per
 * discount group (`*_bp` columns, basis points; null = not discounted). A bill keeps a snapshot of the policy it
 * used, so changing a policy never alters an issued bill.
 *
 * A custom policy (`is_custom`) has no group rates: the discount is typed on the bill. `reference_type` makes the bill
 * name the record it is given for (`DiscountReferenceType`); `approval` makes its discount wait for the cash in-charge.
 *
 * General Patient (`GENERAL`) is the default: a General bill sent without a policy takes it, and exams added later to
 * a bill whose policy needs approval are discounted at its rates while that discount waits for the cash in-charge.
 */
#[Table('sh_discount_policies')]
#[Fillable([
    'code', 'name', 'patient_type', 'sort_order', 'pathology_regular_bp', 'pathology_special_bp', 'imaging_bp',
    'ct_mri_bp', 'vaccination_bp', 'physiotherapy_bp', 'daycare_bp', 'blood_bank_bp', 'outsourcing_bp', 'is_custom', 'reference_type',
    'approval', 'is_active',
])]
#[UseFactory(DiscountPolicyFactory::class)]
final class DiscountPolicy extends Model
{
    /** @use HasFactory<DiscountPolicyFactory> */
    use HasFactory, SoftDeletes;

    /** The General Patient policy's code. */
    public const string GENERAL = 'GENERAL';

    /**
     * The General Patient policy, when it is active.
     */
    public static function general(): ?self
    {
        return self::query()->where('code', self::GENERAL)->where('is_active', true)->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'patient_type' => PatientType::class,
            'is_custom' => 'boolean',
            'reference_type' => DiscountReferenceType::class,
            'approval' => DiscountApproval::class,
            'is_active' => 'boolean',
        ];
    }

    public function rates(): DiscountRates
    {
        return DiscountRates::fromRow($this->getAttributes());
    }
}

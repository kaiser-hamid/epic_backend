<?php

namespace Modules\Shared\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Database\Factories\CorporateEmployeeFactory;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Patient\Enums\BloodGroup;
use Modules\Shared\Patient\Enums\Gender;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Patient\Services\AgeLabel;

/**
 * An employee on a corporate's pre-health checkup list (Marketing > Corporate Checkups), with the exam group they get.
 * Billed once on Corp. Pre-health Entry (`checkupBill`, the live bill); while that bill stands the employee is locked.
 *
 * @property CarbonImmutable $date_of_birth
 */
#[Table('sh_corporate_employees')]
#[Fillable([
    'corporate_id', 'corporate_checkup_group_id', 'employee_code', 'name', 'phone', 'gender', 'age_years', 'date_of_birth',
    'designation', 'blood_group', 'national_id', 'patient_id', 'is_active', 'idempotency_key', 'created_by', 'updated_by',
])]
#[UseFactory(CorporateEmployeeFactory::class)]
final class CorporateEmployee extends Model
{
    /** @use HasFactory<CorporateEmployeeFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'blood_group' => BloodGroup::class,
            'age_years' => 'integer',
            'date_of_birth' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Corporate, $this>
     */
    public function corporate(): BelongsTo
    {
        return $this->belongsTo(Corporate::class)->withTrashed();
    }

    /**
     * @return BelongsTo<CorporateCheckupGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CorporateCheckupGroup::class, 'corporate_checkup_group_id')->withTrashed();
    }

    /**
     * @return BelongsTo<PatientMaster, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(PatientMaster::class, 'patient_id');
    }

    /**
     * The employee's live (not cancelled) checkup bill, if any: at most one.
     *
     * @return HasOne<Billing, $this>
     */
    public function checkupBill(): HasOne
    {
        return $this->hasOne(Billing::class)->where('status', BillingStatus::Active);
    }

    /**
     * Whether a live checkup bill locks the employee. Uses `checkupBill` when loaded.
     */
    public function isBilled(): bool
    {
        return $this->relationLoaded('checkupBill') ? $this->checkupBill !== null : $this->checkupBill()->exists();
    }

    /**
     * The age today, from the date of birth (`AgeLabel`).
     */
    public function ageLabel(): ?string
    {
        $age = $this->date_of_birth->diff(CarbonImmutable::today());

        return AgeLabel::format($age->y, $age->m, $age->d);
    }
}

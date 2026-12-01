<?php

namespace Modules\Shared\Patient\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Patient\Database\Factories\PatientMasterFactory;
use Modules\Shared\Patient\Enums\BloodGroup;
use Modules\Shared\Patient\Enums\Gender;
use Modules\Shared\Patient\Enums\MaritalStatus;
use Modules\Shared\Patient\Enums\PatientTitle;
use Modules\Shared\Patient\Services\AgeLabel;

#[Table('sh_patient_master')]
#[Fillable(['patient_no', 'title', 'name', 'address', 'age_years', 'age_months', 'age_days', 'date_of_birth', 'gender', 'marital_status', 'blood_group', 'phone', 'national_id', 'created_by'])]
#[UseFactory(PatientMasterFactory::class)]
final class PatientMaster extends Model
{
    /** @use HasFactory<PatientMasterFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'title' => PatientTitle::class,
            'date_of_birth' => 'date',
            'gender' => Gender::class,
            'marital_status' => MaritalStatus::class,
            'blood_group' => BloodGroup::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The age as of today, from the date of birth, so it never goes stale. A row without a date of birth falls
     * back to the age typed at registration.
     *
     * @return array{years: ?int, months: ?int, days: ?int}
     */
    public function currentAge(): array
    {
        if ($this->date_of_birth === null) {
            return ['years' => $this->age_years, 'months' => $this->age_months, 'days' => $this->age_days];
        }

        $age = $this->date_of_birth->toImmutable()->startOfDay()->diff(CarbonImmutable::today());

        return ['years' => $age->y, 'months' => $age->m, 'days' => $age->d];
    }

    /**
     * The current age as shown everywhere: "78Y", "5M" or "22D" (see AgeLabel).
     */
    public function ageLabel(): ?string
    {
        $age = $this->currentAge();

        return AgeLabel::format($age['years'], $age['months'], $age['days']);
    }
}

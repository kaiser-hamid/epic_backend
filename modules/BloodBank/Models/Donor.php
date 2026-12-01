<?php

namespace Modules\BloodBank\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\BloodBank\Database\Factories\DonorFactory;
use Modules\BloodBank\Enums\Religion;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Patient\Enums\BloodGroup;
use Modules\Shared\Patient\Enums\Gender;
use Modules\Shared\Patient\Enums\MaritalStatus;
use Modules\Shared\Patient\Services\AgeLabel;

#[Table('bb_donors')]
#[Fillable(['donor_no', 'name', 'father_name', 'date_of_birth', 'age', 'gender', 'marital_status', 'religion', 'blood_group', 'phone', 'address', 'national_id', 'occupation', 'is_regular_volunteer', 'created_by'])]
#[UseFactory(DonorFactory::class)]
final class Donor extends Model
{
    /** @use HasFactory<DonorFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'gender' => Gender::class,
            'marital_status' => MaritalStatus::class,
            'religion' => Religion::class,
            'blood_group' => BloodGroup::class,
            'is_regular_volunteer' => 'boolean',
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
     * @return HasMany<CaseDonor, $this>
     */
    public function caseDonors(): HasMany
    {
        return $this->hasMany(CaseDonor::class, 'donor_id');
    }

    /**
     * The age in whole years as of today, from the date of birth. A donor registered with only an age is aged
     * forward from the registration date, so a returning donor's age never goes stale.
     */
    public function currentAge(): ?int
    {
        $today = CarbonImmutable::today();

        if ($this->date_of_birth !== null) {
            return (int) $this->date_of_birth->toImmutable()->startOfDay()->diffInYears($today);
        }

        if ($this->age === null || $this->created_at === null) {
            return $this->age;
        }

        return $this->age + (int) $this->created_at->toImmutable()->startOfDay()->diffInYears($today);
    }

    /**
     * The current age as shown everywhere: "34Y" (see AgeLabel).
     */
    public function ageLabel(): ?string
    {
        return AgeLabel::format($this->currentAge());
    }
}

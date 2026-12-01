<?php

namespace Modules\BloodBank\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\BloodBank\Database\Factories\SampleFactory;
use Modules\BloodBank\Enums\SampleStatus;
use Modules\BloodBank\Enums\SampleSubject;
use Modules\Shared\Auth\Models\User;

#[Table('bb_samples')]
#[Fillable(['sample_no', 'case_id', 'case_donor_id', 'subject_type', 'collected_at', 'collected_by', 'status'])]
#[UseFactory(SampleFactory::class)]
final class Sample extends Model
{
    /** @use HasFactory<SampleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject_type' => SampleSubject::class,
            'status' => SampleStatus::class,
            'collected_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PatientCase, $this>
     */
    public function patientCase(): BelongsTo
    {
        return $this->belongsTo(PatientCase::class, 'case_id');
    }

    /**
     * @return BelongsTo<CaseDonor, $this>
     */
    public function caseDonor(): BelongsTo
    {
        return $this->belongsTo(CaseDonor::class, 'case_donor_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    /**
     * @return HasMany<TestResult, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(TestResult::class, 'sample_id');
    }
}

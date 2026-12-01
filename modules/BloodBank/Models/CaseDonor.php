<?php

namespace Modules\BloodBank\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\BloodBank\Database\Factories\CaseDonorFactory;
use Modules\BloodBank\Enums\CaseDonorSource;
use Modules\BloodBank\Enums\CaseDonorStatus;
use Modules\Shared\Auth\Models\User;

#[Table('bb_case_donors')]
#[Fillable(['case_id', 'donor_id', 'source', 'unit_id', 'billing_id', 'sequence_no', 'status', 'deferral_reason', 'assessed_by', 'assessed_at', 'idempotency_key'])]
#[UseFactory(CaseDonorFactory::class)]
final class CaseDonor extends Model
{
    /** @use HasFactory<CaseDonorFactory> */
    use HasFactory;

    /**
     * A row is a real donor unless created as a stock unit.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'source' => 'donor',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => CaseDonorSource::class,
            'status' => CaseDonorStatus::class,
            'assessed_at' => 'datetime',
        ];
    }

    /**
     * A stock unit standing in for a donor (its sample, serology and label go through the donor steps).
     */
    public function isStock(): bool
    {
        return $this->source === CaseDonorSource::Stock;
    }

    /**
     * The stock unit of a stock row; null for a real donor.
     *
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    /**
     * @return BelongsTo<PatientCase, $this>
     */
    public function patientCase(): BelongsTo
    {
        return $this->belongsTo(PatientCase::class, 'case_id');
    }

    /**
     * @return BelongsTo<Donor, $this>
     */
    public function donor(): BelongsTo
    {
        return $this->belongsTo(Donor::class, 'donor_id');
    }

    /**
     * @return HasOne<DonorScreening, $this>
     */
    public function screening(): HasOne
    {
        return $this->hasOne(DonorScreening::class, 'case_donor_id');
    }

    /**
     * The physician who accepted or deferred the donor.
     *
     * @return BelongsTo<User, $this>
     */
    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }

    /**
     * @return HasMany<Collection, $this>
     */
    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class, 'case_donor_id');
    }

    /**
     * @return HasMany<Sample, $this>
     */
    public function samples(): HasMany
    {
        return $this->hasMany(Sample::class, 'case_donor_id');
    }
}

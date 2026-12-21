<?php

namespace Modules\Lab\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Lab\Enums\LabOrderStatus;
use Modules\Lab\Policies\LabOrderPolicy;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Patient\Models\PatientMaster;

/**
 * A bill's lab order, opened with the bill: its tubes, report pages and tests.
 */
#[Table('lab_orders')]
#[UsePolicy(LabOrderPolicy::class)]
#[Fillable(['billing_id', 'branch_id', 'patient_master_id', 'status', 'created_by'])]
final class LabOrder extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => LabOrderStatus::class];
    }

    /**
     * @return BelongsTo<Billing, $this>
     */
    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class);
    }

    /**
     * @return BelongsTo<PatientMaster, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(PatientMaster::class, 'patient_master_id');
    }

    /**
     * @return HasMany<LabSample, $this>
     */
    public function samples(): HasMany
    {
        return $this->hasMany(LabSample::class)->orderBy('id');
    }

    /**
     * @return HasMany<LabReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(LabReport::class)->orderBy('position');
    }

    /**
     * @return HasMany<LabTest, $this>
     */
    public function tests(): HasMany
    {
        return $this->hasMany(LabTest::class)->orderBy('id');
    }
}

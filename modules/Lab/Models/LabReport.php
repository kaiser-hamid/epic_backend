<?php

namespace Modules\Lab\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Lab\Enums\LabReportStatus;
use Modules\Shared\TestCatalog\Models\ReportGroup;

/**
 * A report page of a bill: the bill's Group Report exams of one report group, or one Single Report exam (a panel with
 * all its sample collections). `report_header` is the group's, as it was when the page was made.
 */
#[Table('lab_reports')]
#[Fillable(['lab_order_id', 'report_group_id', 'report_header', 'position', 'status'])]
final class LabReport extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => LabReportStatus::class];
    }

    /**
     * @return BelongsTo<LabOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class, 'lab_order_id');
    }

    /**
     * @return BelongsTo<ReportGroup, $this>
     */
    public function reportGroup(): BelongsTo
    {
        return $this->belongsTo(ReportGroup::class);
    }

    /**
     * @return HasMany<LabTest, $this>
     */
    public function tests(): HasMany
    {
        return $this->hasMany(LabTest::class)->orderBy('id');
    }
}

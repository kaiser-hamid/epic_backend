<?php

namespace Modules\Lab\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Lab\Enums\LabTestStatus;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * One billed exam (`test_item_id` = `part_item_id`), or one sample collection of a billed panel (`part_item_id` is the
 * exam collected), in its tube and on its report page (none for No Report).
 */
#[Table('lab_tests')]
#[Fillable(['lab_order_id', 'billing_item_id', 'test_item_id', 'part_item_id', 'lab_sample_id', 'lab_report_id', 'status'])]
final class LabTest extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => LabTestStatus::class];
    }

    /**
     * @return BelongsTo<LabSample, $this>
     */
    public function sample(): BelongsTo
    {
        return $this->belongsTo(LabSample::class, 'lab_sample_id');
    }

    /**
     * @return BelongsTo<LabReport, $this>
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(LabReport::class, 'lab_report_id');
    }

    /**
     * @return BelongsTo<BillingItem, $this>
     */
    public function billingItem(): BelongsTo
    {
        return $this->belongsTo(BillingItem::class);
    }

    /**
     * The billed exam (`test_item_id`). Not named `testItem()`: Pint's PHPUnit casing rule snake-cases methods
     * starting with "test" in classes whose name ends in "Test".
     *
     * @return BelongsTo<TestItem, $this>
     */
    public function billedTestItem(): BelongsTo
    {
        return $this->belongsTo(TestItem::class, 'test_item_id')->withTrashed();
    }

    /**
     * The exam collected: the billed exam itself, or one sample collection of a billed panel.
     *
     * @return BelongsTo<TestItem, $this>
     */
    public function part(): BelongsTo
    {
        return $this->belongsTo(TestItem::class, 'part_item_id')->withTrashed();
    }
}

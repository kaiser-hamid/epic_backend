<?php

namespace Modules\Shared\Billing\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\Billing\Database\Factories\BillingItemFactory;
use Modules\Shared\Billing\Enums\DeliveryStatus;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Enums\TestType;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A bill line. `test_type`, `item_kind`, `opens_record` (its department was a `process` one), `discount_group` and
 * `discount_not_allowed` (never discounted, not even by rounding or an approval)
 * are snapshots of the catalog when billed. Exam lines have a `delivery_status` and, when the exam has delivery
 * hours, a `delivery_at`. `discount_amount` includes the line's share of the bill's rounding
 * (`rounding_discount_amount`), and `discount_rate_bp` is the effective rate.
 */
#[Table('sh_billing_items')]
#[Fillable([
    'billing_id', 'test_item_id', 'test_type', 'item_kind', 'opens_record', 'discount_group', 'discount_not_allowed',
    'delivery_status',
    'delivery_at', 'quantity', 'rate', 'amount', 'discount_rate_bp', 'discount_amount', 'rounding_discount_amount',
    'net_amount',
])]
#[UseFactory(BillingItemFactory::class)]
final class BillingItem extends Model
{
    /** @use HasFactory<BillingItemFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'test_type' => TestType::class,
            'item_kind' => TestItemKind::class,
            'opens_record' => 'boolean',
            'discount_group' => DiscountGroup::class,
            'discount_not_allowed' => 'boolean',
            'delivery_status' => DeliveryStatus::class,
            'delivery_at' => 'datetime',
        ];
    }

    /**
     * Whether the line's report is ready after the bill's delivery time, so the line shows its own: false once the
     * bill's time covers it.
     */
    public function deliversAfter(?CarbonInterface $billDeliveryAt): bool
    {
        return $this->delivery_at !== null && $billDeliveryAt !== null && $this->delivery_at->greaterThan($billDeliveryAt);
    }

    /**
     * @return BelongsTo<Billing, $this>
     */
    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class, 'billing_id');
    }

    /**
     * @return BelongsTo<TestItem, $this>
     */
    public function testItem(): BelongsTo
    {
        return $this->belongsTo(TestItem::class, 'test_item_id');
    }
}

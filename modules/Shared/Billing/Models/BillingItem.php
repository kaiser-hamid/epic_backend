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
use Modules\Shared\Billing\Enums\BillingItemStatus;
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
 * (`rounding_discount_amount`) and of the extra discount given on top of the policy by Post Order Discount
 * (`extra_discount_amount`), and `discount_rate_bp` is the effective rate; `policyDiscountAmount()` is the rest. `proxy_name` is the exam's name for this
 * bill only (Order Update): screens and reports show `displayName()`, while bill copies and the payment gateway keep
 * the catalog name. A line Post Order Exam Cancel took off the bill is `cancelled` (with when, by whom and why) and
 * stays on it; the bill's totals and copies cover its active lines only.
 */
#[Table('sh_billing_items')]
#[Fillable([
    'billing_id', 'test_item_id', 'proxy_name', 'test_type', 'item_kind', 'opens_record', 'discount_group', 'discount_not_allowed',
    'delivery_status',
    'delivery_at', 'quantity', 'rate', 'amount', 'discount_rate_bp', 'discount_amount', 'rounding_discount_amount',
    'extra_discount_amount', 'net_amount', 'status', 'cancelled_at', 'cancelled_by', 'cancellation_reason',
    'added_in_change_id',
])]
#[UseFactory(BillingItemFactory::class)]
final class BillingItem extends Model
{
    /** @use HasFactory<BillingItemFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['extra_discount_amount' => 0];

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
            'status' => BillingItemStatus::class,
            'cancelled_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status !== BillingItemStatus::Cancelled;
    }

    /**
     * The policy's part of the line's discount: without its rounding share and its extra discount.
     */
    public function policyDiscountAmount(): int
    {
        return $this->discount_amount - $this->rounding_discount_amount - $this->extra_discount_amount;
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
     * The name screens and reports show for this line: its proxy name when the bill has one, else the catalog name.
     * Needs `testItem` loaded.
     */
    public function displayName(): string
    {
        return $this->proxy_name ?? $this->testItem->name;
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

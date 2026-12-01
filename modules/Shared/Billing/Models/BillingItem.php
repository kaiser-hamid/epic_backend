<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\Billing\Database\Factories\BillingItemFactory;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Enums\TestType;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A bill line. `test_type`, `opens_record` (its department was a `process` one) and `discount_group` are
 * snapshots of the catalog when billed.
 */
#[Table('sh_billing_items')]
#[Fillable([
    'billing_id', 'test_item_id', 'test_type', 'opens_record', 'discount_group', 'quantity', 'rate', 'amount',
    'discount_rate_bp', 'discount_amount', 'net_amount',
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
            'opens_record' => 'boolean',
            'discount_group' => DiscountGroup::class,
        ];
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

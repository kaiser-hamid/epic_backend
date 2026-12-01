<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The discount policy a bill applied (one per bill), snapshotted (`name`, `rates`: discount group → basis points)
 * so later policy changes never alter the bill. `amount` is the bill's total discount in paisa.
 */
#[Table('sh_billing_discounts')]
#[Fillable(['billing_id', 'discount_policy_id', 'name', 'rates', 'amount'])]
final class BillingDiscount extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rates' => 'array',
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
     * @return BelongsTo<DiscountPolicy, $this>
     */
    public function discountPolicy(): BelongsTo
    {
        return $this->belongsTo(DiscountPolicy::class, 'discount_policy_id');
    }
}

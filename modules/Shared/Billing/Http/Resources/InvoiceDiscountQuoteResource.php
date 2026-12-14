<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Data\PricedExtraDiscount;

/**
 * A Post Order Discount quote: the extra discount (`extra_amount`, and `extra_percent` of `base_amount`, the bill's
 * exams and services that may be discounted), the bill's current one (`previous_extra_amount`), the largest allowed
 * (`max_amount`) and the bill after it (`bill`, with what stays due).
 *
 * @property PricedExtraDiscount $resource
 */
final class InvoiceDiscountQuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $priced = $this->resource;
        $totals = $priced->totals;
        $paid = $priced->billing->paid_amount;

        return [
            'base_amount' => $priced->baseAmount,
            'max_amount' => $priced->maxAmount,
            'previous_extra_amount' => $priced->previousExtraAmount,
            'extra_amount' => $priced->extraAmount,
            'extra_percent' => $priced->rateBp !== null
                ? $priced->rateBp / 100
                : ($priced->baseAmount === 0 ? 0 : round($priced->extraAmount * 100 / $priced->baseAmount, 2)),
            'bill' => [
                'subtotal_amount' => $totals->subtotalAmount,
                'discount_amount' => $totals->discountAmount,
                'amount' => $totals->amount,
                'paid_amount' => $paid,
                'due_amount' => max(0, $totals->amount - $paid),
            ],
        ];
    }
}

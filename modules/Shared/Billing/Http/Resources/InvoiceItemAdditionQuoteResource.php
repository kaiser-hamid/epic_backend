<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Data\PricedItemAddition;
use Modules\Shared\Billing\Data\PricedLine;
use Modules\Shared\Billing\Exceptions\UrgentDeliveryMismatch;

/**
 * An Exam Add quote: each new line as it would be billed (`items`, in the order sent), their totals (`added`), the
 * bill after the add (`bill`, with what is due then), the policy the new lines are discounted at (`discount_name`:
 * the bill's own, or General Patient when the bill's needs approval), whether that discount waits for approval, whether the
 * patient type allows a due, and what saving would refuse (`warnings`).
 *
 * @property PricedItemAddition $resource
 */
final class InvoiceItemAdditionQuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $priced = $this->resource;
        $billing = $priced->billing;
        $bill = $priced->billAmounts();

        return [
            'discount_name' => $priced->discountName,
            'requires_approval' => $priced->requiresApproval,
            'allows_due' => $billing->patient_type->allowsDue(),
            'added' => $priced->addedAmounts(),
            'bill' => [
                'subtotal_amount' => $bill->subtotalAmount,
                'discount_amount' => $bill->discountAmount,
                'amount' => $bill->amount,
                'paid_amount' => $billing->paid_amount,
                'due_amount' => max(0, $bill->amount - $billing->paid_amount),
            ],
            'warnings' => $priced->urgentDeliveryMismatch === null ? [] : [[
                'code' => UrgentDeliveryMismatch::CODE,
                'message' => $priced->urgentDeliveryMismatch,
            ]],
            'items' => array_map(function (PricedLine $line) use ($priced): array {
                $delivery = $priced->deliveries[$line->testItemId];

                return [
                    'test_item_id' => $line->testItemId,
                    'kind' => $line->kind->value,
                    'delivery_status' => $delivery->status?->value,
                    'delivery_at' => $delivery->deliveryAt?->toIso8601String(),
                    'quantity' => $line->quantity,
                    'rate' => $line->rate,
                    'amount' => $line->amount,
                    'discount_percent' => $line->discountRateBp === null ? null : $line->discountRateBp / 100,
                    'discount_amount' => $line->discountAmount,
                    'rounding_discount_amount' => $line->roundingDiscountAmount,
                    'net_amount' => $line->netAmount,
                ];
            }, $priced->addedLines()),
        ];
    }
}

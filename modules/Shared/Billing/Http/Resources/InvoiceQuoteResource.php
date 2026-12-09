<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Data\PricedInvoice;
use Modules\Shared\Billing\Data\PricedLine;
use Modules\Shared\Billing\Exceptions\UrgentDeliveryMismatch;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Server-computed totals of a bill being filled in, in paisa: `subtotal_amount` − `discount_amount` = `amount`
 * (payable, floored to 10 taka; the cut-off is part of the line discounts). `test_types` lists the distinct test
 * types on the bill; `record_test_types` those with a process line, whose module opens a record and may need
 * `test_type_details` (with `blood_bank` the bill needs "Care of").
 *
 * `delivery_at` is the bill's delivery time: the one sent, else the earliest exam line's (`default_delivery_at`),
 * null when no line has one. Each line has its `kind`, `delivery_status` (exam lines only), `delivery_at` and
 * `shows_delivery_time` (it is ready after the bill's time, so the form shows its own). `discount_percent` is the
 * line's effective rate, its share of the rounding included (`rounding_discount_amount`).
 *
 * For a custom policy, `custom_discount` gives the typed discount as both `amount` (paisa) and `percent` of
 * `base_amount` (the amount of the lines it reaches), so the form fills the field the cashier did not type; null
 * until one is typed. `discount_policy.requires_approval`: saving leaves the discount pending approval.
 *
 * `warnings` (`[{code, message}]`) lists what saving would refuse: `URGENT_DELIVERY_MISMATCH`.
 *
 * @property PricedInvoice $resource
 */
final class InvoiceQuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $priced = $this->resource;
        $totals = $priced->totals;
        $policy = $priced->discountPolicy;

        return [
            'test_types' => array_map(fn (TestType $testType): string => $testType->value, $priced->testTypes()),
            'record_test_types' => array_map(fn (TestType $testType): string => $testType->value, $priced->recordTestTypes()),
            'patient_type' => $priced->patientType->value,
            'allows_due' => $priced->patientType->allowsDue(),
            'discount_policy' => $policy === null ? null : [
                'id' => $policy->id,
                'name' => $policy->name,
                'rates' => DiscountRatesResource::make($policy->rates()->toArray()),
                'is_custom' => $policy->is_custom,
                'requires_approval' => $policy->approval !== null,
            ],
            'custom_discount' => $priced->customDiscount === null ? null : [
                'amount' => $priced->customDiscount->amount,
                'percent' => $priced->customDiscount->rateBp / 100,
                'base_amount' => $priced->customDiscount->baseAmount,
            ],
            'subtotal_amount' => $totals->subtotalAmount,
            'discount_amount' => $totals->discountAmount,
            'amount' => $totals->amount,
            'delivery_at' => $priced->deliveryAt?->toIso8601String(),
            'default_delivery_at' => $priced->defaultDeliveryAt?->toIso8601String(),
            'warnings' => $priced->urgentDeliveryMismatch === null ? [] : [[
                'code' => UrgentDeliveryMismatch::CODE,
                'message' => $priced->urgentDeliveryMismatch,
            ]],
            'items' => array_map(function (PricedLine $line) use ($priced): array {
                $delivery = $priced->deliveryOf($line->testItemId);

                return [
                    'test_item_id' => $line->testItemId,
                    'test_type' => $priced->testTypeOf($line->testItemId)->value,
                    'kind' => $line->kind->value,
                    'opens_record' => $priced->opensRecord($line->testItemId),
                    'discount_group' => $line->discountGroup?->value,
                    'discount_not_allowed' => $line->discountNotAllowed,
                    'delivery_status' => $delivery->status?->value,
                    'delivery_at' => $delivery->deliveryAt?->toIso8601String(),
                    'shows_delivery_time' => $priced->deliversAfterBill($line->testItemId),
                    'quantity' => $line->quantity,
                    'rate' => $line->rate,
                    'amount' => $line->amount,
                    'discount_percent' => $line->discountRateBp === null ? null : $line->discountRateBp / 100,
                    'discount_amount' => $line->discountAmount,
                    'rounding_discount_amount' => $line->roundingDiscountAmount,
                    'net_amount' => $line->netAmount,
                ];
            }, $totals->lines),
        ];
    }
}

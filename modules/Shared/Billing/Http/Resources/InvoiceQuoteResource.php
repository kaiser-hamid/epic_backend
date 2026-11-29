<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Data\PricedInvoice;
use Modules\Shared\Billing\Data\PricedLine;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Server-computed totals of a bill being filled in, in paisa: `subtotal_amount` − `discount_amount` +
 * `rounding_amount` = `amount` (payable). `test_types` lists the distinct test types on the bill;
 * `record_test_types` those with a process line, whose module opens a record and may need `test_type_details`
 * (with `blood_bank` the bill needs "Care of").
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
        $totals = $this->resource->totals;
        $policy = $this->resource->discountPolicy;

        return [
            'test_types' => array_map(fn (TestType $testType): string => $testType->value, $this->resource->testTypes()),
            'record_test_types' => array_map(fn (TestType $testType): string => $testType->value, $this->resource->recordTestTypes()),
            'patient_type' => $this->resource->patientType->value,
            'allows_due' => $this->resource->patientType->allowsDue(),
            'discount_policy' => $policy === null ? null : [
                'id' => $policy->id,
                'name' => $policy->name,
                'rates' => DiscountRatesResource::make($policy->rates()->toArray()),
            ],
            'subtotal_amount' => $totals->subtotalAmount,
            'discount_amount' => $totals->discountAmount,
            'rounding_amount' => $totals->roundingAmount,
            'amount' => $totals->amount,
            'items' => array_map(fn (PricedLine $line): array => [
                'test_item_id' => $line->testItemId,
                'test_type' => $this->resource->testTypeOf($line->testItemId)->value,
                'opens_record' => $this->resource->opensRecord($line->testItemId),
                'discount_group' => $line->discountGroup?->value,
                'quantity' => $line->quantity,
                'rate' => $line->rate,
                'amount' => $line->amount,
                'discount_percent' => $line->discountRateBp === null ? null : $line->discountRateBp / 100,
                'discount_amount' => $line->discountAmount,
                'net_amount' => $line->netAmount,
            ], $totals->lines),
        ];
    }
}

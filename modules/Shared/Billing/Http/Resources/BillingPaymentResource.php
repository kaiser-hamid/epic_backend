<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\BillingPayment;

/**
 * One amount received on a bill (the payment ledger). `received_by` is null for a payment the minute sync recorded.
 *
 * @mixin BillingPayment
 */
final class BillingPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'label' => $this->kind->label(),
            'method' => $this->method->value,
            'amount' => $this->amount,
            'remarks' => $this->remarks,
            'gateway_transaction_no' => $this->gateway_transaction_no,
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver === null
                ? null
                : ['id' => $this->receiver->id, 'name' => $this->receiver->name]),
            'received_at' => $this->received_at->toIso8601String(),
        ];
    }
}

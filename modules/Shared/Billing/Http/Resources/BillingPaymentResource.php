<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\BillingPayment;

/**
 * One amount received on a bill (the payment ledger). An Other Payment names its `provider` (`PaymentProvider`, with
 * `provider_label`) and `transaction_id`; both are null on cash.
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
            'provider' => $this->provider?->value,
            'provider_label' => $this->provider?->label(),
            'transaction_id' => $this->transaction_id,
            'amount' => $this->amount,
            'remarks' => $this->remarks,
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver === null
                ? null
                : ['id' => $this->receiver->id, 'name' => $this->receiver->name]),
            'received_at' => $this->received_at->toIso8601String(),
        ];
    }
}

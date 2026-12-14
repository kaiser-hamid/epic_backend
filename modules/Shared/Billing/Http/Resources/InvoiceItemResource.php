<?php

namespace Modules\Shared\Billing\Http\Resources;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\BillingItem;

/**
 * A bill line. Code, `catalog_name` and department come from the catalog; `name` is what screens show: the bill's
 * `proxy_name` for the exam when it has one (Order Update), else the catalog name. `test_type`, `kind`, `opens_record`,
 * `discount_group`, `discount_not_allowed` (never discounted), rate, gross `amount`, the discount it got and
 * `net_amount` are the billed snapshot.
 * `discount_percent` is the effective rate, its share of the bill's rounding (`rounding_discount_amount`) and of the
 * extra discount given on top of the policy (`extra_discount_amount`, Post Order Discount) included.
 * Exam lines have a `delivery_status` and, when the exam has delivery hours, a `delivery_at`;
 * `shows_delivery_time` is true when the line is ready after the bill's delivery time. `status` is `active` or
 * `cancelled` (Exam Cancel), with `cancellation` (when, why) on a cancelled line.
 *
 * @mixin BillingItem
 */
final class InvoiceItemResource extends JsonResource
{
    /**
     * @param  CarbonInterface|null  $billDeliveryAt  the bill's delivery time, to tell whether the line shows its own
     */
    public function __construct(BillingItem $resource, private readonly ?CarbonInterface $billDeliveryAt = null)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'test_item_id' => $this->test_item_id,
            'test_type' => $this->test_type->value,
            'kind' => $this->item_kind->value,
            'opens_record' => $this->opens_record,
            'discount_group' => $this->discount_group?->value,
            'discount_not_allowed' => $this->discount_not_allowed,
            'code' => $this->whenLoaded('testItem', fn () => $this->testItem->code),
            'name' => $this->whenLoaded('testItem', fn (): string => $this->displayName()),
            'catalog_name' => $this->whenLoaded('testItem', fn () => $this->testItem->name),
            'proxy_name' => $this->proxy_name,
            'department_name' => $this->whenLoaded('testItem', fn () => $this->testItem->department_name),
            'delivery_status' => $this->delivery_status?->value,
            'delivery_at' => $this->delivery_at?->toIso8601String(),
            'shows_delivery_time' => $this->deliversAfter($this->billDeliveryAt),
            'quantity' => $this->quantity,
            'rate' => $this->rate,
            'amount' => $this->amount,
            'discount_percent' => $this->discount_rate_bp === null ? null : $this->discount_rate_bp / 100,
            'discount_amount' => $this->discount_amount,
            'rounding_discount_amount' => $this->rounding_discount_amount,
            'extra_discount_amount' => $this->extra_discount_amount,
            'net_amount' => $this->net_amount,
            'status' => $this->status->value,
            'added_in_change_id' => $this->added_in_change_id,
            'cancellation' => $this->cancelled_at === null ? null : [
                'cancelled_at' => $this->cancelled_at->toIso8601String(),
                'reason' => $this->cancellation_reason,
            ],
        ];
    }
}

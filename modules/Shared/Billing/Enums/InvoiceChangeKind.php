<?php

namespace Modules\Shared\Billing\Enums;

/**
 * What a change to an issued bill was (`sh_billing_changes.kind`). `OrderUpdated`: its remarks, marketing staff
 * reference or exam display names changed (Order Update).
 */
enum InvoiceChangeKind: string
{
    case OrderUpdated = 'order_updated';

    public function label(): string
    {
        return match ($this) {
            self::OrderUpdated => 'Order updated',
        };
    }
}

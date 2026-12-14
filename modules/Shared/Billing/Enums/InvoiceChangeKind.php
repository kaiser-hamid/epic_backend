<?php

namespace Modules\Shared\Billing\Enums;

/**
 * What a change to an issued bill was (`sh_billing_changes.kind`). `OrderUpdated`: its remarks, marketing staff
 * reference or exam display names changed (Order Update). `OrderCancelled`: the whole bill was cancelled (Order
 * Cancel); what was paid on it became refund due. `ItemsCancelled`: some lines were taken off and the bill repriced
 * (Post Order Exam Cancel); what was paid past the new payable became refund due. `ItemsAdded`: exams were added to
 * the bill (Post Order Exam Add), with any cash taken for them. `DiscountChanged`: the cash in-charge set the extra
 * discount given on top of the bill's policy (Post Order Discount). `ReferralChanged`: its referring doctor (or self
 * referral) or second doctor changed (Post Order Referral Change).
 */
enum InvoiceChangeKind: string
{
    case OrderUpdated = 'order_updated';
    case OrderCancelled = 'order_cancelled';
    case ItemsCancelled = 'items_cancelled';
    case ItemsAdded = 'items_added';
    case DiscountChanged = 'discount_changed';
    case ReferralChanged = 'referral_changed';

    public function label(): string
    {
        return match ($this) {
            self::OrderUpdated => 'Order updated',
            self::OrderCancelled => 'Order cancelled',
            self::ItemsCancelled => 'Exams cancelled',
            self::ItemsAdded => 'Exams added',
            self::DiscountChanged => 'Discount changed',
            self::ReferralChanged => 'Referral changed',
        };
    }
}

<?php

namespace Modules\Shared\Billing\Enums;

/**
 * Where a bill's payment stands.
 *
 * - Cash bills are `Paid` or `Due` (a due is allowed at the counter).
 * - Online bills start `AwaitingPayment` while the patient's link is open, become `PartiallyPaid` when the
 *   gateway reports less than the payable, `Paid` once it is all received, or `LinkExpired` when the link
 *   expired or could not be sent (Resend Link reopens it).
 */
enum PaymentStatus: string
{
    case Paid = 'paid';
    case Due = 'due';
    case AwaitingPayment = 'awaiting_payment';
    case PartiallyPaid = 'partially_paid';
    case LinkExpired = 'link_expired';

    /**
     * The status of a bill just saved: online bills wait for their link, unless nothing is payable.
     */
    public static function initial(PaymentMethod $method, int $amount, int $paidAmount): self
    {
        if ($paidAmount >= $amount) {
            return self::Paid;
        }

        return $method === PaymentMethod::Online ? self::AwaitingPayment : self::Due;
    }

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }
}

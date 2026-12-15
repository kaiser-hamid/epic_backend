<?php

namespace Modules\Shared\Billing\Enums;

/**
 * Where a bill's payment link stands at the payment relay (EPRS `link_status`). `Unregistered` is LIS's own: the
 * relay does not know the bill (it was never registered there).
 *
 * - `Active`: the patient can open the link and pay.
 * - `Expired`: unpaid past its expiry; registering the bill again reopens it.
 * - `Disabled`: closed for good, because it was paid or staff stopped online payment.
 */
enum PaymentLinkStatus: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Disabled = 'disabled';
    case Unregistered = 'unregistered';
}

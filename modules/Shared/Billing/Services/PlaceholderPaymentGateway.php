<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Support\Str;
use Modules\Shared\Billing\Contracts\PaymentGateway;
use Modules\Shared\Billing\Data\GatewayPayment;
use Modules\Shared\Billing\Data\OnlinePaymentRequest;
use Modules\Shared\Billing\Data\PaymentLink;

/**
 * Stand-in until the payment relay service exists: no link is texted and nothing is called. Every bill is
 * reported paid in full on the first status check, so the online flow can be walked end to end.
 */
final class PlaceholderPaymentGateway implements PaymentGateway
{
    public function requestPayment(OnlinePaymentRequest $request): PaymentLink
    {
        $reference = 'PLACEHOLDER-'.Str::upper(Str::random(12));

        return new PaymentLink($reference, "https://pay.invalid/{$reference}");
    }

    public function paymentStatus(OnlinePaymentRequest $request): GatewayPayment
    {
        return new GatewayPayment($request->amount, 'PLACEHOLDER-'.$request->invoiceNo);
    }
}

<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Shared\Billing\Actions\RefreshInvoicePayment;
use Modules\Shared\Billing\Actions\SendPaymentLink;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\Billing;

/**
 * The online payment of a saved bill: Refresh Invoice and Resend Link on the bill form.
 */
final class InvoicePaymentController
{
    public function __construct(
        private readonly RefreshInvoicePayment $refreshInvoicePayment,
        private readonly SendPaymentLink $sendPaymentLink,
    ) {}

    public function refresh(Request $request, Billing $billing): InvoiceResource
    {
        return InvoiceResource::make($this->refreshInvoicePayment->handle($request->user(), $billing));
    }

    public function resendLink(Request $request, Billing $billing): InvoiceResource
    {
        return InvoiceResource::make($this->sendPaymentLink->handle($request->user(), $billing));
    }
}

<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Shared\Billing\Actions\ChangeInvoiceReferral;
use Modules\Shared\Billing\Data\ChangeInvoiceReferralData;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\Billing;

/**
 * Post Order Referral Change: answers with the bill, its history and payments.
 */
final class InvoiceReferralController
{
    public function __construct(private readonly ChangeInvoiceReferral $changeInvoiceReferral) {}

    public function update(Request $request, Billing $billing, ChangeInvoiceReferralData $data): InvoiceResource
    {
        return InvoiceResource::make($this->changeInvoiceReferral->handle($request->user(), $billing, $data));
    }
}

<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Shared\Billing\Actions\CollectInvoiceDue;
use Modules\Shared\Billing\Actions\PrintInvoicePayment;
use Modules\Shared\Billing\Data\CollectDueData;
use Modules\Shared\Billing\Data\PrintInvoiceData;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingPayment;
use Modules\Shared\Printing\Data\PdfDocument;

/**
 * Due Collection: take a bill's due in cash, and print a payment's receipt (the updated Customer Copy).
 */
final class InvoiceDueController
{
    public function __construct(
        private readonly CollectInvoiceDue $collectInvoiceDue,
        private readonly PrintInvoicePayment $printInvoicePayment,
    ) {}

    public function store(Request $request, Billing $billing, CollectDueData $data): InvoiceResource
    {
        return InvoiceResource::make($this->collectInvoiceDue->handle($request->user(), $billing, $data));
    }

    public function print(Request $request, Billing $billing, BillingPayment $payment, PrintInvoiceData $data): PdfDocument
    {
        return $this->printInvoicePayment->handle($request->user(), $payment, $data);
    }
}

<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Shared\Billing\Actions\CancelInvoice;
use Modules\Shared\Billing\Data\CancelInvoiceData;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\Billing;

/**
 * Cancel Invoice on the bill page.
 */
final class InvoiceCancellationController
{
    public function __construct(private readonly CancelInvoice $cancelInvoice) {}

    public function store(Request $request, Billing $billing, CancelInvoiceData $data): InvoiceResource
    {
        return InvoiceResource::make($this->cancelInvoice->handle($request->user(), $billing, $data));
    }
}

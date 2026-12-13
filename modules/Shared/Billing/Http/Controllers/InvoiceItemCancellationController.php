<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Shared\Billing\Actions\CancelInvoiceItems;
use Modules\Shared\Billing\Data\CancelInvoiceItemsData;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\Billing;

/**
 * Post Order Exam Cancel: takes lines off an issued bill and answers with the repriced bill, its history and payments.
 */
final class InvoiceItemCancellationController
{
    public function __construct(private readonly CancelInvoiceItems $cancelInvoiceItems) {}

    public function store(Request $request, Billing $billing, CancelInvoiceItemsData $data): InvoiceResource
    {
        return InvoiceResource::make($this->cancelInvoiceItems->handle($request->user(), $billing, $data));
    }
}

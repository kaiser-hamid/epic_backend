<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Shared\Billing\Actions\UpdateInvoice;
use Modules\Shared\Billing\Data\UpdateInvoiceData;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\Billing;

/**
 * Order Update: an issued bill's remarks, marketing staff reference and proxy exam names.
 */
final class InvoiceUpdateController
{
    public function __construct(private readonly UpdateInvoice $updateInvoice) {}

    public function update(Request $request, Billing $billing, UpdateInvoiceData $data): InvoiceResource
    {
        return InvoiceResource::make($this->updateInvoice->handle($request->user(), $billing, $data));
    }
}

<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Billing\Actions\RefundInvoice;
use Modules\Shared\Billing\Data\RefundInvoiceData;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\ListRefunds;

/**
 * The Refunded list (bills owing money back, `sh.billing.refund.due.view`, or refunded, `sh.billing.refund.done.view`)
 * and Refund Only (a refund paid in
 * cash; `sh.billing.refund`). The refund's receipt prints through Due Collection's payment print.
 */
final class InvoiceRefundController
{
    public function __construct(
        private readonly ListRefunds $listRefunds,
        private readonly RefundInvoice $refundInvoice,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return InvoiceResource::collection($this->listRefunds->get($request->user(), $request));
    }

    public function store(Request $request, Billing $billing, RefundInvoiceData $data): InvoiceResource
    {
        return InvoiceResource::make($this->refundInvoice->handle($request->user(), $billing, $data));
    }
}

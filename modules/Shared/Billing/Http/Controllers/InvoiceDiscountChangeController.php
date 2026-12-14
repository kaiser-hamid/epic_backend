<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Shared\Billing\Actions\ChangeInvoiceDiscount;
use Modules\Shared\Billing\Data\ChangeInvoiceDiscountData;
use Modules\Shared\Billing\Data\QuoteInvoiceDiscountData;
use Modules\Shared\Billing\Http\Resources\InvoiceDiscountQuoteResource;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\QuoteInvoiceDiscount;

/**
 * Post Order Discount: the quote, and setting the extra discount on top of the bill's policy (answering with the bill,
 * its history and payments, and `discount_change_id`).
 */
final class InvoiceDiscountChangeController
{
    public function __construct(
        private readonly QuoteInvoiceDiscount $quoteInvoiceDiscount,
        private readonly ChangeInvoiceDiscount $changeInvoiceDiscount,
    ) {}

    public function quote(Billing $billing, QuoteInvoiceDiscountData $data): InvoiceDiscountQuoteResource
    {
        return InvoiceDiscountQuoteResource::make($this->quoteInvoiceDiscount->get($billing, $data));
    }

    public function update(Request $request, Billing $billing, ChangeInvoiceDiscountData $data): InvoiceResource
    {
        return InvoiceResource::make($this->changeInvoiceDiscount->handle($request->user(), $billing, $data));
    }
}

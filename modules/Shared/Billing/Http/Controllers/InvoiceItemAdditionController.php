<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Billing\Actions\AddInvoiceItems;
use Modules\Shared\Billing\Actions\PrintInvoiceChange;
use Modules\Shared\Billing\Data\AddedItemsData;
use Modules\Shared\Billing\Data\AddInvoiceItemsData;
use Modules\Shared\Billing\Data\PrintInvoiceData;
use Modules\Shared\Billing\Http\Resources\CollectionItemResource;
use Modules\Shared\Billing\Http\Resources\InvoiceItemAdditionQuoteResource;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Queries\QuoteInvoiceItemAddition;
use Modules\Shared\Billing\Queries\ResolveAddedCollectionItems;
use Modules\Shared\Printing\Data\PdfDocument;

/**
 * Post Order Exam Add: the quote and Add Vacuette for the exams being added, the add itself (answering with the bill,
 * its history and payments, and `added_change_id`), and the print of what a change (an add, a Post Order Discount)
 * hands over.
 */
final class InvoiceItemAdditionController
{
    public function __construct(
        private readonly QuoteInvoiceItemAddition $quoteInvoiceItemAddition,
        private readonly ResolveAddedCollectionItems $resolveAddedCollectionItems,
        private readonly AddInvoiceItems $addInvoiceItems,
        private readonly PrintInvoiceChange $printInvoiceChange,
    ) {}

    public function quote(Billing $billing, AddedItemsData $data): InvoiceItemAdditionQuoteResource
    {
        return InvoiceItemAdditionQuoteResource::make($this->quoteInvoiceItemAddition->get($billing, $data));
    }

    public function collectionItems(Billing $billing, AddedItemsData $data): AnonymousResourceCollection
    {
        return CollectionItemResource::collection($this->resolveAddedCollectionItems->get($billing, $data));
    }

    public function store(Request $request, Billing $billing, AddInvoiceItemsData $data): InvoiceResource
    {
        return InvoiceResource::make($this->addInvoiceItems->handle($request->user(), $billing, $data));
    }

    public function print(Request $request, Billing $billing, BillingChange $change, PrintInvoiceData $data): PdfDocument
    {
        return $this->printInvoiceChange->handle($request->user(), $change, $data);
    }
}

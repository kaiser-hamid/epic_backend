<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Billing\Actions\CreateInvoice;
use Modules\Shared\Billing\Actions\PreviewInvoice;
use Modules\Shared\Billing\Actions\PreviewPrescription;
use Modules\Shared\Billing\Actions\PrintInvoice;
use Modules\Shared\Billing\Data\CollectionItemsData;
use Modules\Shared\Billing\Data\CreateInvoiceData;
use Modules\Shared\Billing\Data\FindInvoiceData;
use Modules\Shared\Billing\Data\InvoiceCopiesData;
use Modules\Shared\Billing\Data\PrintInvoiceData;
use Modules\Shared\Billing\Data\QuoteInvoiceData;
use Modules\Shared\Billing\Http\Resources\CollectionItemResource;
use Modules\Shared\Billing\Http\Resources\InvoiceCopyResource;
use Modules\Shared\Billing\Http\Resources\InvoiceQuoteResource;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\FindInvoiceByNumber;
use Modules\Shared\Billing\Queries\ListInvoiceCopies;
use Modules\Shared\Billing\Queries\ListInvoices;
use Modules\Shared\Billing\Queries\QuoteInvoice;
use Modules\Shared\Billing\Queries\ResolveCollectionItems;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Printing\Data\PdfDocument;

final class InvoiceController
{
    public function __construct(
        private readonly ListInvoices $listInvoices,
        private readonly ShowInvoice $showInvoice,
        private readonly CreateInvoice $createInvoice,
        private readonly QuoteInvoice $quoteInvoice,
        private readonly PrintInvoice $printInvoice,
        private readonly PreviewInvoice $previewInvoice,
        private readonly PreviewPrescription $previewPrescription,
        private readonly ResolveCollectionItems $resolveCollectionItems,
        private readonly FindInvoiceByNumber $findInvoiceByNumber,
        private readonly ListInvoiceCopies $listInvoiceCopies,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return InvoiceResource::collection($this->listInvoices->get($request));
    }

    /**
     * 201 for a new bill; 200 with the bill already saved when the form's idempotency key is resubmitted.
     */
    public function store(Request $request, CreateInvoiceData $data): InvoiceResource
    {
        return InvoiceResource::make($this->createInvoice->handle($request->user(), $data));
    }

    public function quote(QuoteInvoiceData $data): InvoiceQuoteResource
    {
        return InvoiceQuoteResource::make($this->quoteInvoice->get($data));
    }

    public function collectionItems(CollectionItemsData $data): AnonymousResourceCollection
    {
        return CollectionItemResource::collection($this->resolveCollectionItems->get($data));
    }

    /**
     * The bill page: the bill with its payments and change history (Money Receipt's reprints).
     */
    public function show(Billing $billing): InvoiceResource
    {
        return InvoiceResource::make($this->showInvoice->withHistory($billing));
    }

    /**
     * A post-order form's invoice scan: the bill with its history, or 404 `INVOICE_NOT_FOUND`.
     */
    public function find(FindInvoiceData $data): InvoiceResource
    {
        return InvoiceResource::make($this->findInvoiceByNumber->get($data));
    }

    public function preview(Billing $billing, InvoiceCopiesData $copies): PdfDocument
    {
        return $this->previewInvoice->handle($billing, only: $copies->copies);
    }

    public function previewCustomerCopy(Billing $billing): PdfDocument
    {
        return $this->previewInvoice->handle($billing, customerCopyOnly: true);
    }

    public function prescription(Billing $billing): PdfDocument
    {
        return $this->previewPrescription->handle($billing);
    }

    public function print(Request $request, Billing $billing, PrintInvoiceData $data, InvoiceCopiesData $copies): PdfDocument
    {
        return $this->printInvoice->handle($request->user(), $billing, $data, $copies);
    }

    /**
     * Money Receipt's copy selection: the bill's copies with the tests each lists.
     */
    public function copies(Billing $billing): InvoiceCopyResource
    {
        return InvoiceCopyResource::make($this->listInvoiceCopies->get($billing));
    }
}

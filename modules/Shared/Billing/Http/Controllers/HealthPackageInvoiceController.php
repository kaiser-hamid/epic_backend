<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Billing\Actions\CreateHealthPackageInvoice;
use Modules\Shared\Billing\Data\BillableHealthPackagesData;
use Modules\Shared\Billing\Data\CreateHealthPackageInvoiceData;
use Modules\Shared\Billing\Http\Resources\HealthPackageInvoiceDefaultsResource;
use Modules\Shared\Billing\Http\Resources\HealthPackageResource;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Queries\DefaultHealthPackageDoctor;
use Modules\Shared\Billing\Queries\ListBillableHealthPackages;

/**
 * Health Package Entry: the packages it offers, what it starts with, and the bill it saves.
 */
final class HealthPackageInvoiceController
{
    public function __construct(
        private readonly ListBillableHealthPackages $listPackages,
        private readonly DefaultHealthPackageDoctor $defaultDoctor,
        private readonly CreateHealthPackageInvoice $createInvoice,
    ) {}

    public function packages(BillableHealthPackagesData $data): AnonymousResourceCollection
    {
        return HealthPackageResource::collection($this->listPackages->get($data));
    }

    public function defaults(): HealthPackageInvoiceDefaultsResource
    {
        return new HealthPackageInvoiceDefaultsResource($this->defaultDoctor->get());
    }

    /**
     * 201 for a new bill; 200 with the bill already saved when the form's idempotency key is resubmitted.
     */
    public function store(Request $request, CreateHealthPackageInvoiceData $data): InvoiceResource
    {
        return InvoiceResource::make($this->createInvoice->handle($request->user(), $data));
    }
}

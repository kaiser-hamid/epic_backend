<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Billing\Actions\CreateCorporateCheckupInvoice;
use Modules\Shared\Billing\Data\CheckupCompanySearchData;
use Modules\Shared\Billing\Data\CheckupEmployeeSearchData;
use Modules\Shared\Billing\Data\CreateCorporateCheckupInvoiceData;
use Modules\Shared\Billing\Http\Resources\CheckupCompanyOptionResource;
use Modules\Shared\Billing\Http\Resources\CheckupEmployeeResource;
use Modules\Shared\Billing\Http\Resources\InvoiceResource;
use Modules\Shared\Billing\Models\CorporateEmployee;
use Modules\Shared\Billing\Queries\SearchCheckupCompanies;
use Modules\Shared\Billing\Queries\SearchCheckupEmployees;
use Modules\Shared\Billing\Queries\ShowCheckupEmployee;

/**
 * Corp. Pre-health Entry: the companies and employees it offers, the picked employee with their exam group, and the
 * bill it saves.
 */
final class CorporateCheckupInvoiceController
{
    public function __construct(
        private readonly SearchCheckupCompanies $searchCompanies,
        private readonly SearchCheckupEmployees $searchEmployees,
        private readonly ShowCheckupEmployee $showEmployee,
        private readonly CreateCorporateCheckupInvoice $createInvoice,
    ) {}

    public function companies(CheckupCompanySearchData $data): AnonymousResourceCollection
    {
        return CheckupCompanyOptionResource::collection($this->searchCompanies->get($data));
    }

    public function employees(CheckupEmployeeSearchData $data): AnonymousResourceCollection
    {
        return CheckupEmployeeResource::collection($this->searchEmployees->get($data));
    }

    public function employee(CorporateEmployee $employee): CheckupEmployeeResource
    {
        return CheckupEmployeeResource::make($this->showEmployee->get($employee));
    }

    /**
     * 201 for a new bill; 200 with the bill already saved when the form's idempotency key is resubmitted.
     */
    public function store(Request $request, CreateCorporateCheckupInvoiceData $data): InvoiceResource
    {
        return InvoiceResource::make($this->createInvoice->handle($request->user(), $data));
    }
}

<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Billing\Actions\CreateDiscountReference;
use Modules\Shared\Billing\Actions\UpdateDiscountReference;
use Modules\Shared\Billing\Data\DiscountReferenceData;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Http\Resources\CorporateCheckupCompanyResource;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Queries\ListCorporateCheckupCompanies;
use Modules\Shared\Billing\Queries\ShowCorporateCheckupCompany;

/**
 * Marketing > Corporate Checkups (`/api/billing/corporate-checkups`): the corporates engaged for the pre-health
 * checkup, one of them, and Add / Edit. A company is an entry of the corporates list (`sh_corporates`, also kept under
 * Config > Marketing), saved by the same Actions.
 */
final class CorporateCheckupCompanyController
{
    public function __construct(
        private readonly ListCorporateCheckupCompanies $listCompanies,
        private readonly ShowCorporateCheckupCompany $showCompany,
        private readonly CreateDiscountReference $createCorporate,
        private readonly UpdateDiscountReference $updateCorporate,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return CorporateCheckupCompanyResource::collection($this->listCompanies->get($request));
    }

    public function show(Corporate $checkupCompany): CorporateCheckupCompanyResource
    {
        return CorporateCheckupCompanyResource::make($this->showCompany->get($checkupCompany));
    }

    public function store(DiscountReferenceData $data): CorporateCheckupCompanyResource
    {
        return CorporateCheckupCompanyResource::make($this->createCorporate->handle(DiscountReferenceType::Corporate, $data));
    }

    public function update(Corporate $checkupCompany, DiscountReferenceData $data): CorporateCheckupCompanyResource
    {
        return CorporateCheckupCompanyResource::make($this->updateCorporate->handle(DiscountReferenceType::Corporate, $checkupCompany, $data));
    }
}

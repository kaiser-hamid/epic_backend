<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Billing\Actions\CreateCorporateCheckupGroup;
use Modules\Shared\Billing\Actions\UpdateCorporateCheckupGroup;
use Modules\Shared\Billing\Data\CollectionItemsData;
use Modules\Shared\Billing\Data\CorporateCheckupGroupData;
use Modules\Shared\Billing\Data\QuoteHealthPackageData;
use Modules\Shared\Billing\Http\Resources\CollectionItemResource;
use Modules\Shared\Billing\Http\Resources\CorporateCheckupGroupResource;
use Modules\Shared\Billing\Http\Resources\HealthPackageQuoteResource;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;
use Modules\Shared\Billing\Queries\ListCorporateCheckupGroups;
use Modules\Shared\Billing\Queries\QuoteHealthPackage;
use Modules\Shared\Billing\Queries\ResolveCollectionItems;
use Modules\Shared\Billing\Queries\ShowCorporateCheckupGroup;

/**
 * A company's Exam Groups (`/api/billing/corporate-checkups/{company}/groups`): the list, one group, Add and Edit, plus
 * the group form's live totals (`quote`) and its Add Vacuette (`collection-items`, an adult's needle), worked out as
 * for a health package.
 */
final class CorporateCheckupGroupController
{
    public function __construct(
        private readonly ListCorporateCheckupGroups $listGroups,
        private readonly ShowCorporateCheckupGroup $showGroup,
        private readonly QuoteHealthPackage $quoteGroup,
        private readonly ResolveCollectionItems $resolveCollectionItems,
        private readonly CreateCorporateCheckupGroup $createGroup,
        private readonly UpdateCorporateCheckupGroup $updateGroup,
    ) {}

    public function index(Request $request, Corporate $checkupCompany): AnonymousResourceCollection
    {
        return CorporateCheckupGroupResource::collection($this->listGroups->get($checkupCompany, $request));
    }

    public function show(Corporate $checkupCompany, CorporateCheckupGroup $group): CorporateCheckupGroupResource
    {
        return CorporateCheckupGroupResource::make($this->showGroup->get($group));
    }

    public function store(Request $request, Corporate $checkupCompany, CorporateCheckupGroupData $data): CorporateCheckupGroupResource
    {
        return CorporateCheckupGroupResource::make($this->createGroup->handle($request->user(), $checkupCompany, $data));
    }

    public function update(Request $request, Corporate $checkupCompany, CorporateCheckupGroup $group, CorporateCheckupGroupData $data): CorporateCheckupGroupResource
    {
        return CorporateCheckupGroupResource::make($this->updateGroup->handle($request->user(), $group, $data));
    }

    public function quote(QuoteHealthPackageData $data): HealthPackageQuoteResource
    {
        return HealthPackageQuoteResource::make($this->quoteGroup->get($data));
    }

    public function collectionItems(CollectionItemsData $data): AnonymousResourceCollection
    {
        return CollectionItemResource::collection($this->resolveCollectionItems->get($data));
    }
}

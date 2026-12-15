<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Billing\Actions\CreateHealthPackage;
use Modules\Shared\Billing\Actions\UpdateHealthPackage;
use Modules\Shared\Billing\Data\CollectionItemsData;
use Modules\Shared\Billing\Data\HealthPackageData;
use Modules\Shared\Billing\Data\QuoteHealthPackageData;
use Modules\Shared\Billing\Http\Resources\CollectionItemResource;
use Modules\Shared\Billing\Http\Resources\HealthPackageQuoteResource;
use Modules\Shared\Billing\Http\Resources\HealthPackageResource;
use Modules\Shared\Billing\Models\HealthPackage;
use Modules\Shared\Billing\Queries\ListHealthPackages;
use Modules\Shared\Billing\Queries\QuoteHealthPackage;
use Modules\Shared\Billing\Queries\ResolveCollectionItems;
use Modules\Shared\Billing\Queries\ShowHealthPackage;

/**
 * Marketing > Health Packages (`/api/billing/health-packages`): the list, one package, Add and Edit, plus the form's
 * live totals (`quote`) and its Add Vacuette (`collection-items`, an adult's needle).
 */
final class HealthPackageController
{
    public function __construct(
        private readonly ListHealthPackages $listHealthPackages,
        private readonly ShowHealthPackage $showHealthPackage,
        private readonly QuoteHealthPackage $quoteHealthPackage,
        private readonly ResolveCollectionItems $resolveCollectionItems,
        private readonly CreateHealthPackage $createHealthPackage,
        private readonly UpdateHealthPackage $updateHealthPackage,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return HealthPackageResource::collection($this->listHealthPackages->get($request));
    }

    public function show(HealthPackage $healthPackage): HealthPackageResource
    {
        return HealthPackageResource::make($this->showHealthPackage->get($healthPackage));
    }

    public function store(Request $request, HealthPackageData $data): HealthPackageResource
    {
        return HealthPackageResource::make($this->createHealthPackage->handle($request->user(), $data));
    }

    public function update(Request $request, HealthPackage $healthPackage, HealthPackageData $data): HealthPackageResource
    {
        return HealthPackageResource::make($this->updateHealthPackage->handle($request->user(), $healthPackage, $data));
    }

    public function quote(QuoteHealthPackageData $data): HealthPackageQuoteResource
    {
        return HealthPackageQuoteResource::make($this->quoteHealthPackage->get($data));
    }

    public function collectionItems(CollectionItemsData $data): AnonymousResourceCollection
    {
        return CollectionItemResource::collection($this->resolveCollectionItems->get($data));
    }
}

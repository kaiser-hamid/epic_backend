<?php

namespace Modules\Shared\TestCatalog\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\TestCatalog\Actions\CreateUrgentDeliveryItem;
use Modules\Shared\TestCatalog\Actions\UpdateUrgentDeliveryItem;
use Modules\Shared\TestCatalog\Data\UrgentDeliveryItemData;
use Modules\Shared\TestCatalog\Http\Resources\UrgentDeliveryItemResource;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Queries\ListUrgentDeliveryItems;

/**
 * Diagnostic System > Configuration > Urgent Delivery: the urgent delivery items (`/api/catalog/urgent-delivery-items`).
 */
final class UrgentDeliveryItemController
{
    public function __construct(
        private readonly ListUrgentDeliveryItems $listUrgentDeliveryItems,
        private readonly CreateUrgentDeliveryItem $createUrgentDeliveryItem,
        private readonly UpdateUrgentDeliveryItem $updateUrgentDeliveryItem,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return UrgentDeliveryItemResource::collection($this->listUrgentDeliveryItems->get($request));
    }

    public function store(Request $request, UrgentDeliveryItemData $data): UrgentDeliveryItemResource
    {
        return UrgentDeliveryItemResource::make($this->createUrgentDeliveryItem->handle($request->user(), $data));
    }

    public function update(TestItem $urgentDeliveryItem, UrgentDeliveryItemData $data): UrgentDeliveryItemResource
    {
        return UrgentDeliveryItemResource::make($this->updateUrgentDeliveryItem->handle($urgentDeliveryItem, $data));
    }
}

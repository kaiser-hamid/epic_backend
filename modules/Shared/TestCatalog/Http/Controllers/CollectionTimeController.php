<?php

namespace Modules\Shared\TestCatalog\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\TestCatalog\Actions\CreateCollectionTime;
use Modules\Shared\TestCatalog\Actions\UpdateCollectionTime;
use Modules\Shared\TestCatalog\Data\CollectionTimeData;
use Modules\Shared\TestCatalog\Http\Resources\CollectionTimeResource;
use Modules\Shared\TestCatalog\Models\CollectionTime;
use Modules\Shared\TestCatalog\Queries\ListCollectionTimes;

/**
 * Diagnostic System > Configuration > Collection Times (`/api/catalog/collection-times`).
 */
final class CollectionTimeController
{
    public function __construct(
        private readonly ListCollectionTimes $listCollectionTimes,
        private readonly CreateCollectionTime $createCollectionTime,
        private readonly UpdateCollectionTime $updateCollectionTime,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return CollectionTimeResource::collection($this->listCollectionTimes->get($request));
    }

    public function store(CollectionTimeData $data): CollectionTimeResource
    {
        return CollectionTimeResource::make($this->createCollectionTime->handle($data));
    }

    public function update(CollectionTime $collectionTime, CollectionTimeData $data): CollectionTimeResource
    {
        return CollectionTimeResource::make($this->updateCollectionTime->handle($collectionTime, $data));
    }
}

<?php

namespace Modules\Shared\TestCatalog\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\TestCatalog\Actions\CreateConsumable;
use Modules\Shared\TestCatalog\Actions\UpdateConsumable;
use Modules\Shared\TestCatalog\Data\ConsumableData;
use Modules\Shared\TestCatalog\Data\ConsumableReservedCodeOptionsData;
use Modules\Shared\TestCatalog\Http\Resources\ConsumableResource;
use Modules\Shared\TestCatalog\Http\Resources\ReservedExamCodeOptionResource;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Queries\ListConsumables;
use Modules\Shared\TestCatalog\Queries\ListReservedExamCodeOptions;

/**
 * Diagnostic System > Configuration > Consumables: the needles, tubes and containers (`/api/catalog/consumables`),
 * plus the reserved code options of the Add form.
 */
final class ConsumableController
{
    public function __construct(
        private readonly ListConsumables $listConsumables,
        private readonly ListReservedExamCodeOptions $listReservedCodeOptions,
        private readonly CreateConsumable $createConsumable,
        private readonly UpdateConsumable $updateConsumable,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ConsumableResource::collection($this->listConsumables->get($request));
    }

    public function store(Request $request, ConsumableData $data): ConsumableResource
    {
        return ConsumableResource::make($this->createConsumable->handle($request->user(), $data));
    }

    public function update(TestItem $consumable, ConsumableData $data): ConsumableResource
    {
        return ConsumableResource::make($this->updateConsumable->handle($consumable, $data));
    }

    public function reservedCodeOptions(ConsumableReservedCodeOptionsData $data): AnonymousResourceCollection
    {
        return ReservedExamCodeOptionResource::collection($this->listReservedCodeOptions->forConsumable($data));
    }
}

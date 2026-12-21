<?php

namespace Modules\Shared\TestCatalog\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\TestCatalog\Actions\CreateSampleType;
use Modules\Shared\TestCatalog\Actions\UpdateSampleType;
use Modules\Shared\TestCatalog\Data\SampleTypeData;
use Modules\Shared\TestCatalog\Http\Resources\SampleTypeResource;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Queries\ListSampleTypes;

/**
 * Diagnostic System > Configuration > Sample Types (`/api/catalog/sample-types`).
 */
final class SampleTypeController
{
    public function __construct(
        private readonly ListSampleTypes $listSampleTypes,
        private readonly CreateSampleType $createSampleType,
        private readonly UpdateSampleType $updateSampleType,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return SampleTypeResource::collection($this->listSampleTypes->get($request));
    }

    public function store(SampleTypeData $data): SampleTypeResource
    {
        return SampleTypeResource::make($this->createSampleType->handle($data));
    }

    public function update(SampleType $sampleType, SampleTypeData $data): SampleTypeResource
    {
        return SampleTypeResource::make($this->updateSampleType->handle($sampleType, $data));
    }
}

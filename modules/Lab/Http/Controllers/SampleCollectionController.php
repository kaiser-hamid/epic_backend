<?php

namespace Modules\Lab\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Lab\Actions\CollectLabSamples;
use Modules\Lab\Actions\PrintLabSampleLabels;
use Modules\Lab\Actions\SplitLabSample;
use Modules\Lab\Data\CollectLabSamplesData;
use Modules\Lab\Data\FindSampleCollectionData;
use Modules\Lab\Data\PrintLabSampleLabelsData;
use Modules\Lab\Data\SplitLabSampleData;
use Modules\Lab\Http\Resources\LabSampleCollectionResource;
use Modules\Lab\Http\Resources\LabSampleRowResource;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Queries\ListLabSamples;
use Modules\Lab\Queries\ShowLabSampleCollection;

final class SampleCollectionController
{
    public function __construct(
        private readonly ShowLabSampleCollection $showLabSampleCollection,
        private readonly ListLabSamples $listLabSamples,
        private readonly CollectLabSamples $collectLabSamples,
        private readonly SplitLabSample $splitLabSample,
        private readonly PrintLabSampleLabels $printLabSampleLabels,
    ) {}

    public function lookup(FindSampleCollectionData $data): LabSampleCollectionResource
    {
        return LabSampleCollectionResource::make($this->showLabSampleCollection->find($data));
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return LabSampleRowResource::collection($this->listLabSamples->get($request));
    }

    public function collect(Request $request, LabOrder $order, CollectLabSamplesData $data): JsonResponse
    {
        return LabSampleCollectionResource::make($this->collectLabSamples->handle($request->user(), $order, $data))
            ->response()
            ->setStatusCode(201);
    }

    public function split(Request $request, LabSample $sample, SplitLabSampleData $data): LabSampleCollectionResource
    {
        return LabSampleCollectionResource::make($this->splitLabSample->handle($request->user(), $sample, $data));
    }

    public function printLabels(Request $request, LabOrder $order, PrintLabSampleLabelsData $data): LabSampleCollectionResource
    {
        return LabSampleCollectionResource::make($this->printLabSampleLabels->handle($request->user(), $order, $data));
    }
}

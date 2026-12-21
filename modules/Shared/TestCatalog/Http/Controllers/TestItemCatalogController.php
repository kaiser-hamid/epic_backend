<?php

namespace Modules\Shared\TestCatalog\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\TestCatalog\Actions\CreateTestItem;
use Modules\Shared\TestCatalog\Actions\UpdateTestItem;
use Modules\Shared\TestCatalog\Data\ReservedExamCodeOptionsData;
use Modules\Shared\TestCatalog\Data\TestItemData;
use Modules\Shared\TestCatalog\Http\Resources\CollectionTimeResource;
use Modules\Shared\TestCatalog\Http\Resources\ContainerOptionResource;
use Modules\Shared\TestCatalog\Http\Resources\DepartmentResource;
use Modules\Shared\TestCatalog\Http\Resources\ReportGroupResource;
use Modules\Shared\TestCatalog\Http\Resources\ReservedExamCodeOptionResource;
use Modules\Shared\TestCatalog\Http\Resources\SampleTypeResource;
use Modules\Shared\TestCatalog\Http\Resources\TestItemRecordResource;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Queries\ListContainerOptions;
use Modules\Shared\TestCatalog\Queries\ListDepartmentOptions;
use Modules\Shared\TestCatalog\Queries\ListExamSettingOptions;
use Modules\Shared\TestCatalog\Queries\ListReservedExamCodeOptions;
use Modules\Shared\TestCatalog\Queries\ListTestItems;

/**
 * Diagnostic System > Configuration > Exams: the test catalog's items (`/api/catalog/test-items`), plus the
 * department, container, sample type, collection time, report group and reserved code options of its forms.
 */
final class TestItemCatalogController
{
    public function __construct(
        private readonly ListTestItems $listTestItems,
        private readonly ListDepartmentOptions $listDepartmentOptions,
        private readonly ListContainerOptions $listContainerOptions,
        private readonly ListReservedExamCodeOptions $listReservedExamCodeOptions,
        private readonly ListExamSettingOptions $listExamSettingOptions,
        private readonly CreateTestItem $createTestItem,
        private readonly UpdateTestItem $updateTestItem,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return TestItemRecordResource::collection($this->listTestItems->get($request));
    }

    public function show(TestItem $testItem): TestItemRecordResource
    {
        return TestItemRecordResource::make($testItem->load('department'));
    }

    public function store(Request $request, TestItemData $data): TestItemRecordResource
    {
        return TestItemRecordResource::make($this->createTestItem->handle($request->user(), $data));
    }

    public function update(TestItem $testItem, TestItemData $data): TestItemRecordResource
    {
        return TestItemRecordResource::make($this->updateTestItem->handle($testItem, $data));
    }

    public function departmentOptions(): AnonymousResourceCollection
    {
        return DepartmentResource::collection($this->listDepartmentOptions->get());
    }

    public function containerOptions(): AnonymousResourceCollection
    {
        return ContainerOptionResource::collection($this->listContainerOptions->get());
    }

    public function sampleTypeOptions(): AnonymousResourceCollection
    {
        return SampleTypeResource::collection($this->listExamSettingOptions->sampleTypes());
    }

    public function collectionTimeOptions(): AnonymousResourceCollection
    {
        return CollectionTimeResource::collection($this->listExamSettingOptions->collectionTimes());
    }

    public function reportGroupOptions(): AnonymousResourceCollection
    {
        return ReportGroupResource::collection($this->listExamSettingOptions->reportGroups());
    }

    public function reservedCodeOptions(ReservedExamCodeOptionsData $data): AnonymousResourceCollection
    {
        return ReservedExamCodeOptionResource::collection($this->listReservedExamCodeOptions->get($data));
    }
}

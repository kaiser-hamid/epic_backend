<?php

namespace Modules\Shared\TestCatalog\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\TestCatalog\Actions\CreateReportGroup;
use Modules\Shared\TestCatalog\Actions\UpdateReportGroup;
use Modules\Shared\TestCatalog\Data\ReportGroupData;
use Modules\Shared\TestCatalog\Http\Resources\ReportGroupResource;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Modules\Shared\TestCatalog\Queries\ListReportGroups;

/**
 * Diagnostic System > Configuration > Report Groups (`/api/catalog/report-groups`).
 */
final class ReportGroupController
{
    public function __construct(
        private readonly ListReportGroups $listReportGroups,
        private readonly CreateReportGroup $createReportGroup,
        private readonly UpdateReportGroup $updateReportGroup,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ReportGroupResource::collection($this->listReportGroups->get($request));
    }

    public function store(ReportGroupData $data): ReportGroupResource
    {
        return ReportGroupResource::make($this->createReportGroup->handle($data));
    }

    public function update(ReportGroup $reportGroup, ReportGroupData $data): ReportGroupResource
    {
        return ReportGroupResource::make($this->updateReportGroup->handle($reportGroup, $data));
    }
}

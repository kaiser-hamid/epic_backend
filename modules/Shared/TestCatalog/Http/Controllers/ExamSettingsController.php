<?php

namespace Modules\Shared\TestCatalog\Http\Controllers;

use Modules\Shared\TestCatalog\Actions\UpdateExamCollections;
use Modules\Shared\TestCatalog\Actions\UpdateExamSampleReport;
use Modules\Shared\TestCatalog\Actions\UpdateExamVacuette;
use Modules\Shared\TestCatalog\Data\ExamCollectionsData;
use Modules\Shared\TestCatalog\Data\ExamSampleReportData;
use Modules\Shared\TestCatalog\Data\ExamVacuetteData;
use Modules\Shared\TestCatalog\Http\Resources\ExamSettingsResource;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Queries\ShowExamSettings;

/**
 * Diagnostic System > Configuration > Exams > Additional Settings (`/api/catalog/test-items/{id}/settings`): an
 * exam's Sample & Report, Vacuette & Needle and Sample Collections tabs. Each save answers with every tab again.
 */
final class ExamSettingsController
{
    public function __construct(
        private readonly ShowExamSettings $showExamSettings,
        private readonly UpdateExamSampleReport $updateExamSampleReport,
        private readonly UpdateExamVacuette $updateExamVacuette,
        private readonly UpdateExamCollections $updateExamCollections,
    ) {}

    public function show(TestItem $testItem): ExamSettingsResource
    {
        return ExamSettingsResource::make($this->showExamSettings->get($testItem));
    }

    public function updateSampleReport(TestItem $testItem, ExamSampleReportData $data): ExamSettingsResource
    {
        return ExamSettingsResource::make($this->updateExamSampleReport->handle($testItem, $data));
    }

    public function updateVacuette(TestItem $testItem, ExamVacuetteData $data): ExamSettingsResource
    {
        return ExamSettingsResource::make($this->updateExamVacuette->handle($testItem, $data));
    }

    public function updateCollections(TestItem $testItem, ExamCollectionsData $data): ExamSettingsResource
    {
        return ExamSettingsResource::make($this->updateExamCollections->handle($testItem, $data));
    }
}

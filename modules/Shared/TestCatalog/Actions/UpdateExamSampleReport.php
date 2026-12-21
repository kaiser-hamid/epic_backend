<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\ExamSampleReportData;
use Modules\Shared\TestCatalog\Data\ExamSettingsView;
use Modules\Shared\TestCatalog\Exceptions\TestItemNotExam;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Queries\ShowExamSettings;
use Modules\Shared\TestCatalog\Services\ExamSettingsAttributes;

/**
 * Saves an exam's Additional Settings > Sample & Report: its sample type and report page. Bills already saved keep
 * the tubes and pages they were given.
 */
final class UpdateExamSampleReport
{
    public function __construct(
        private readonly ExamSettingsAttributes $attributes,
        private readonly AuditLogger $auditLogger,
        private readonly ShowExamSettings $showExamSettings,
    ) {}

    /**
     * @throws TestItemNotExam
     * @throws ValidationException
     */
    public function handle(TestItem $exam, ExamSampleReportData $data): ExamSettingsView
    {
        DB::transaction(function () use ($exam, $data): void {
            $this->attributes->fillSampleReport($exam, $data);
            $changes = $exam->getDirty();

            if ($changes !== []) {
                $original = Arr::only($exam->getOriginal(), array_keys($changes));
                $exam->save();
                $this->auditLogger->record(AuditAction::TestItemSettingsUpdated, $exam, $original, $exam->only(array_keys($changes)));
            }
        });

        return $this->showExamSettings->get($exam);
    }
}

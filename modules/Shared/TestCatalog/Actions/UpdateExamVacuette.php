<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\ExamSettingsView;
use Modules\Shared\TestCatalog\Data\ExamVacuetteData;
use Modules\Shared\TestCatalog\Exceptions\TestItemNotExam;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Queries\ShowExamSettings;
use Modules\Shared\TestCatalog\Services\ExamSettingsAttributes;

/**
 * Saves an exam's Additional Settings > Vacuette & Needle: its tube, needle and collection time, which decide the
 * needles and containers a new bill adds. Bills already saved keep theirs.
 */
final class UpdateExamVacuette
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
    public function handle(TestItem $exam, ExamVacuetteData $data): ExamSettingsView
    {
        DB::transaction(function () use ($exam, $data): void {
            $this->attributes->fillVacuette($exam, $data);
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

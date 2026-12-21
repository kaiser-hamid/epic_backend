<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\ExamCollectionsData;
use Modules\Shared\TestCatalog\Data\ExamSettingsView;
use Modules\Shared\TestCatalog\Exceptions\TestItemNotExam;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Models\TestItemCollection;
use Modules\Shared\TestCatalog\Queries\ShowExamSettings;
use Modules\Shared\TestCatalog\Services\ExamSettingsAttributes;

/**
 * Replaces an exam's Additional Settings > Sample Collections with the list sent, in its order: any makes the exam a
 * panel (GTT), collected as these; none makes it a single exam again. The rows are setup, not records, so the old list
 * is replaced; the audit log keeps it. Bills already saved keep the tubes and pages they were given.
 */
final class UpdateExamCollections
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
    public function handle(TestItem $exam, ExamCollectionsData $data): ExamSettingsView
    {
        DB::transaction(function () use ($exam, $data): void {
            TestItem::query()->whereKey($exam->id)->lockForUpdate()->first();

            $collections = $this->attributes->collections($exam, $data);
            $saved = $exam->collections()->get(['part_item_id', 'sequence', 'own_tube', 'is_active', 'position'])->toArray();

            if ($saved !== $collections) {
                TestItemCollection::query()->where('test_item_id', $exam->id)->delete();
                $exam->collections()->createMany($collections);
                $this->auditLogger->record(AuditAction::TestItemSettingsUpdated, $exam, ['collections' => $saved], ['collections' => $collections]);
            }
        });

        return $this->showExamSettings->get($exam->unsetRelation('collections')->unsetRelation('activeCollections'));
    }
}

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
use Modules\Shared\TestCatalog\Models\TestItemServiceItem;
use Modules\Shared\TestCatalog\Queries\ShowExamSettings;
use Modules\Shared\TestCatalog\Services\ExamSettingsAttributes;

/**
 * Saves an exam's Additional Settings > Vacuette & Needle: whether it takes its own tube and needle, its number of
 * collection times and its service items (the list sent replaces the old one; the audit log keeps it). They decide the
 * needles and tubes a new bill adds and the LAB Nos it opens. Bills already saved keep theirs.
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
            TestItem::query()->whereKey($exam->id)->lockForUpdate()->first();

            $serviceItems = $this->attributes->fillVacuette($exam, $data);
            $savedItems = $exam->serviceItems()->get(['service_item_id', 'is_active', 'position'])->toArray();
            $changes = array_keys($exam->getDirty());
            $old = Arr::only($exam->getOriginal(), $changes);
            $new = $exam->only($changes);

            if ($savedItems !== $serviceItems) {
                TestItemServiceItem::query()->where('test_item_id', $exam->id)->delete();
                $exam->serviceItems()->createMany($serviceItems);
                $old['service_items'] = $savedItems;
                $new['service_items'] = $serviceItems;
            }

            if ($new !== []) {
                $exam->save();
                $this->auditLogger->record(AuditAction::TestItemSettingsUpdated, $exam, $old, $new);
            }
        });

        return $this->showExamSettings->get($exam->unsetRelation('serviceItems')->unsetRelation('activeServiceItems'));
    }
}

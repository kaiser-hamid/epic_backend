<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\TestCatalog\Data\ExamCollectionData;
use Modules\Shared\TestCatalog\Data\ExamCollectionsData;
use Modules\Shared\TestCatalog\Data\ExamSampleReportData;
use Modules\Shared\TestCatalog\Data\ExamServiceItemData;
use Modules\Shared\TestCatalog\Data\ExamVacuetteData;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Enums\ReportType;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Exceptions\TestItemNotExam;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Models\TestItemCollection;

/**
 * Checks an exam's Additional Settings tabs. Every broken rule of a tab is reported at once, on its field. A newly
 * picked sample type, report group, tube, needle or exam must be active; one already saved may stay after it is
 * deactivated.
 *
 * - Only exams have Additional Settings.
 * - Sample & Report: a Group Report needs a report group, and only a Group Report has one.
 * - Vacuette & Needle: each service item is a tube or needle, listed once; at most one active adult and one active
 *   child needle, so billing knows which to add. The number of collection times can't drop below a sequence its
 *   sample collections use.
 * - Sample Collections: each lists an exam, once per sequence, at a sequence up to the exam's number of collection
 *   times. One level only: a group of exams (active rows listing another exam) may not be listed by another exam, and
 *   an exam listed by a group may not become one. An exam that lists only itself (to set its sequence) is not a
 *   group.
 */
final class ExamSettingsAttributes
{
    /**
     * @throws TestItemNotExam
     * @throws ValidationException
     */
    public function fillSampleReport(TestItem $exam, ExamSampleReportData $data): void
    {
        $this->ensureExam($exam);

        $errors = array_filter([
            'sample_type_id' => $this->newlyPicked($data->sampleTypeId, $exam->sample_type_id)
                && ! SampleType::query()->whereKey($data->sampleTypeId)->where('is_active', true)->exists()
                ? 'Pick an active sample type.'
                : null,
            'report_group_id' => match (true) {
                $data->reportType !== ReportType::Group => $data->reportGroupId === null ? null : 'Only a Group Report has a report group.',
                $data->reportGroupId === null => 'Pick the report group this exam shares a page with.',
                $this->newlyPicked($data->reportGroupId, $exam->report_group_id)
                    && ! ReportGroup::query()->whereKey($data->reportGroupId)->where('is_active', true)->exists() => 'Pick an active report group.',
                default => null,
            },
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $exam->fill([
            'sample_type_id' => $data->sampleTypeId,
            'min_collection_volume' => $data->minCollectionVolume,
            'collection_instructions' => $data->collectionInstructions,
            'report_type' => $data->reportType,
            'report_group_id' => $data->reportGroupId,
        ]);
    }

    /**
     * Fills the exam's flags and returns its checked service items, ready to save in order.
     *
     * @return list<array{service_item_id: int, is_active: bool, position: int}>
     *
     * @throws TestItemNotExam
     * @throws ValidationException
     */
    public function fillVacuette(TestItem $exam, ExamVacuetteData $data): array
    {
        $this->ensureExam($exam);

        $savedIds = $exam->serviceItems()->pluck('service_item_id')->all();
        $items = TestItem::query()
            ->findMany(array_map(fn (ExamServiceItemData $row): int => $row->serviceItemId, $data->serviceItems))
            ->keyBy('id');
        $errors = [];
        $seen = [];
        $activeNeedles = ['adult' => 0, 'child' => 0];

        foreach ($data->serviceItems as $index => $row) {
            $item = $items->get($row->serviceItemId);

            $errors["service_items.{$index}.service_item_id"] = match (true) {
                $item === null || $item->kind !== TestItemKind::Consumable || $item->consumable_type === null => 'Pick a tube or needle.',
                ! $item->is_active && ! in_array($item->id, $savedIds, true) => 'Pick an active tube or needle.',
                isset($seen[$item->id]) => 'This item is already listed.',
                default => null,
            };
            $seen[$row->serviceItemId] = true;

            if ($row->isActive && $item?->consumable_type === ConsumableType::Needle) {
                $activeNeedles[$item->is_child ? 'child' : 'adult']++;
            }
        }

        $errors['service_items'] = match (true) {
            $activeNeedles['adult'] > 1 => 'Only one adult needle can be active.',
            $activeNeedles['child'] > 1 => 'Only one child needle can be active.',
            default => null,
        };
        $usedSequence = (int) $exam->collections()->max('sequence');
        $errors['collection_times'] = $usedSequence > ($data->collectionTimes ?? 0)
            ? "Sample Collections use sequence {$usedSequence}; change them first."
            : null;
        $errors = array_filter($errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $exam->fill([
            'collect_individually' => $data->collectIndividually,
            'collect_needle_individually' => $data->collectNeedleIndividually,
            'collection_times' => $data->collectionTimes,
        ]);

        return array_map(fn (ExamServiceItemData $row, int $index): array => [
            'service_item_id' => $row->serviceItemId,
            'is_active' => $row->isActive,
            'position' => $index + 1,
        ], $data->serviceItems, array_keys($data->serviceItems));
    }

    /**
     * The checked sample collections, ready to save in order.
     *
     * @return list<array{part_item_id: int, sequence: int, own_tube: bool, is_active: bool, position: int}>
     *
     * @throws TestItemNotExam
     * @throws ValidationException
     */
    public function collections(TestItem $exam, ExamCollectionsData $data): array
    {
        $this->ensureExam($exam);

        $savedPartIds = $exam->collections()->pluck('part_item_id')->all();
        $savedTimes = TestItem::query()->whereKey($exam->id)->value('collection_times');
        $collectionTimes = $savedTimes === null ? null : (int) $savedTimes;
        $partIds = array_map(fn (ExamCollectionData $collection): int => $collection->partItemId, $data->collections);
        $parts = TestItem::query()->findMany($partIds)->keyBy('id');
        $groupIds = TestItemCollection::query()
            ->whereIn('test_item_id', $partIds)
            ->where('is_active', true)
            ->whereColumn('part_item_id', '!=', 'test_item_id')
            ->distinct()
            ->pluck('test_item_id')
            ->all();
        $errors = [];
        $seen = [];

        foreach ($data->collections as $index => $collection) {
            $part = $parts->get($collection->partItemId);
            $key = "{$collection->partItemId}:{$collection->sequence}";

            $errors["collections.{$index}.sequence"] = $collectionTimes !== null && $collection->sequence > $collectionTimes
                ? "At most {$collectionTimes}, the Number of Collection Time on Vacuette & Needle."
                : null;
            $errors["collections.{$index}.part_item_id"] = match (true) {
                $part === null || $part->kind !== TestItemKind::Exam => 'Pick an exam.',
                ! $part->is_active && ! in_array($part->id, $savedPartIds, true) => 'Pick an active exam.',
                $part->id !== $exam->id && in_array($part->id, $groupIds, true) => "{$part->code} is a group of exams; pick its exams instead.",
                isset($seen[$key]) => 'This exam is already listed at this sequence.',
                default => null,
            };
            $seen[$key] = true;
        }

        $becomesGroup = array_any(
            $data->collections,
            fn (ExamCollectionData $collection): bool => $collection->isActive && $collection->partItemId !== $exam->id,
        );
        $errors['collections'] = match (true) {
            $collectionTimes === null && $data->collections !== [] => 'Nothing is collected: set the Number of Collection Time on Vacuette & Needle first.',
            $becomesGroup => $this->listedByGroupError($exam),
            default => null,
        };
        $errors = array_filter($errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return array_map(fn (ExamCollectionData $collection, int $index): array => [
            'part_item_id' => $collection->partItemId,
            'sequence' => $collection->sequence,
            'own_tube' => $collection->ownTube,
            'is_active' => $collection->isActive,
            'position' => $index + 1,
        ], $data->collections, array_keys($data->collections));
    }

    /**
     * @throws TestItemNotExam
     */
    public function ensureExam(TestItem $item): void
    {
        if ($item->kind !== TestItemKind::Exam) {
            throw new TestItemNotExam;
        }
    }

    private function newlyPicked(?int $picked, ?int $saved): bool
    {
        return $picked !== null && $picked !== $saved;
    }

    private function listedByGroupError(TestItem $exam): ?string
    {
        $group = TestItemCollection::query()
            ->where('part_item_id', $exam->id)
            ->where('test_item_id', '!=', $exam->id)
            ->where('is_active', true)
            ->with('panel')
            ->first()
            ?->panel;

        return $group === null ? null : "This exam is listed by {$group->code}, so it cannot list other exams.";
    }
}

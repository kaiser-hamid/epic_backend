<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\TestCatalog\Data\ExamCollectionData;
use Modules\Shared\TestCatalog\Data\ExamCollectionsData;
use Modules\Shared\TestCatalog\Data\ExamSampleReportData;
use Modules\Shared\TestCatalog\Data\ExamVacuetteData;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\ReportType;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Exceptions\TestItemNotExam;
use Modules\Shared\TestCatalog\Models\CollectionTime;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Models\TestItemCollection;

/**
 * Checks an exam's Additional Settings tabs. Every broken rule of a tab is reported at once, on its field. A newly
 * picked sample type, report group, container or collection time must be active; one already saved may stay after it
 * is deactivated.
 *
 * - Only exams have Additional Settings.
 * - Sample & Report: a Group Report needs a report group, and only a Group Report has one.
 * - Vacuette & Needle: the container is a consumable with the `container` role.
 * - Sample Collections: each is an exam (active when newly added), listed once per collection time. One level only:
 *   a part may not have sample collections of its own (except the exam itself, drawn again later), and an exam that
 *   is a sample collection of another panel may not become a panel.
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
            'report_type' => $data->reportType,
            'report_group_id' => $data->reportGroupId,
        ]);
    }

    /**
     * @throws TestItemNotExam
     * @throws ValidationException
     */
    public function fillVacuette(TestItem $exam, ExamVacuetteData $data): void
    {
        $this->ensureExam($exam);

        $errors = array_filter([
            'container_item_id' => $data->containerItemId === null || $this->isContainer($data->containerItemId, $this->newlyPicked($data->containerItemId, $exam->container_item_id))
                ? null
                : 'Pick an active container.',
            'collection_time_id' => $this->collectionTimeError($data->collectionTimeId, $exam->collection_time_id === null ? [] : [$exam->collection_time_id]),
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $exam->fill([
            'container_item_id' => $data->containerItemId,
            'collect_individually' => $data->collectIndividually,
            'needle' => $data->needle,
            'collection_time_id' => $data->collectionTimeId,
        ]);
    }

    /**
     * The checked sample collections, ready to save in order.
     *
     * @return list<array{part_item_id: int, collection_time_id: int|null, own_tube: bool, position: int}>
     *
     * @throws TestItemNotExam
     * @throws ValidationException
     */
    public function collections(TestItem $exam, ExamCollectionsData $data): array
    {
        $this->ensureExam($exam);

        $saved = $exam->collections()->get();
        $savedPartIds = $saved->pluck('part_item_id')->all();
        $savedTimeIds = $saved->pluck('collection_time_id')->filter()->values()->all();
        $partIds = array_map(fn (ExamCollectionData $collection): int => $collection->partItemId, $data->collections);
        $parts = TestItem::query()->findMany($partIds)->keyBy('id');
        $panelIds = TestItemCollection::query()->whereIn('test_item_id', $partIds)->distinct()->pluck('test_item_id')->all();
        $errors = [];
        $seen = [];

        foreach ($data->collections as $index => $collection) {
            $part = $parts->get($collection->partItemId);
            $key = "{$collection->partItemId}:{$collection->collectionTimeId}";

            $errors["collections.{$index}.part_item_id"] = match (true) {
                $part === null || $part->kind !== TestItemKind::Exam => 'Pick an exam.',
                ! $part->is_active && ! in_array($part->id, $savedPartIds, true) => 'Pick an active exam.',
                $part->id !== $exam->id && in_array($part->id, $panelIds, true) => "{$part->code} has sample collections of its own; pick its parts instead.",
                isset($seen[$key]) => 'This exam is already listed at this collection time.',
                default => null,
            };
            $errors["collections.{$index}.collection_time_id"] = $this->collectionTimeError($collection->collectionTimeId, $savedTimeIds);
            $seen[$key] = true;
        }

        $errors['collections'] = $data->collections === [] ? null : $this->partOfAnotherPanelError($exam);
        $errors = array_filter($errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return array_map(fn (ExamCollectionData $collection, int $index): array => [
            'part_item_id' => $collection->partItemId,
            'collection_time_id' => $collection->collectionTimeId,
            'own_tube' => $collection->ownTube,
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

    private function isContainer(int $id, bool $mustBeActive): bool
    {
        return TestItem::query()
            ->whereKey($id)
            ->where('kind', TestItemKind::Consumable)
            ->where('consumable_role', ConsumableRole::Container)
            ->when($mustBeActive, fn ($query) => $query->where('is_active', true))
            ->exists();
    }

    /**
     * @param  list<int>  $savedIds  collection times already saved on the exam, which may stay after deactivation
     */
    private function collectionTimeError(?int $id, array $savedIds): ?string
    {
        if ($id === null || in_array($id, $savedIds, true)) {
            return null;
        }

        return CollectionTime::query()->whereKey($id)->where('is_active', true)->exists() ? null : 'Pick an active collection time.';
    }

    private function partOfAnotherPanelError(TestItem $exam): ?string
    {
        $panel = TestItemCollection::query()
            ->where('part_item_id', $exam->id)
            ->where('test_item_id', '!=', $exam->id)
            ->with('panel')
            ->first()
            ?->panel;

        return $panel === null ? null : "This exam is a sample collection of {$panel->code}, so it cannot have its own.";
    }
}

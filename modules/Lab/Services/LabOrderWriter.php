<?php

namespace Modules\Lab\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Lab\Enums\LabReportStatus;
use Modules\Lab\Enums\LabSampleStatus;
use Modules\Lab\Enums\LabTestStatus;
use Modules\Lab\Exceptions\LabNumbersExhausted;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Models\LabReport;
use Modules\Lab\Models\LabSample;
use Modules\Shared\Billing\Data\IssuedInvoiceLine;
use Modules\Shared\TestCatalog\Enums\ReportType;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\CollectionPlanner;

/**
 * Puts bill lines on a lab order: their tubes, each with its LAB No, as `CollectionPlanner` groups them (the same plan
 * Add Vacuette billed), their report pages and their tests. Exam lines only; needles, tubes and charges are skipped,
 * and so (for now) is an exam with nothing to collect (no Number of Collection Time).
 *
 * Pages: a Group Report exam joins the order's open page of its group (made on first use), a Single Report exam gets
 * its own page, a No Report exam none; every sample collection of a panel prints on the panel's page.
 */
final class LabOrderWriter
{
    public function __construct(
        private readonly CollectionPlanner $planner,
        private readonly LabNumber $labNumber,
    ) {}

    /**
     * The exam lines of `$lines` that have something to collect, with their test items (and sample collections, report groups) loaded.
     *
     * @param  list<IssuedInvoiceLine>  $lines
     * @return list<array{line: IssuedInvoiceLine, item: TestItem}>
     */
    public function examLines(array $lines): array
    {
        $items = TestItem::query()
            ->withTrashed()
            ->with(['collections.part', 'reportGroup'])
            ->findMany(array_map(fn (IssuedInvoiceLine $line): int => $line->testItemId, $lines))
            ->keyBy('id');

        $examLines = [];

        foreach ($lines as $line) {
            $item = $items->get($line->testItemId);

            if ($item !== null && $item->kind === TestItemKind::Exam && $item->collection_times !== null) {
                $examLines[] = ['line' => $line, 'item' => $item];
            }
        }

        return $examLines;
    }

    /**
     * @param  list<array{line: IssuedInvoiceLine, item: TestItem}>  $examLines  from `examLines()`
     * @return list<LabSample> the tubes made
     *
     * @throws LabNumbersExhausted
     */
    public function add(LabOrder $order, array $examLines, CarbonInterface $at): array
    {
        $plan = $this->planner->plan(array_map(
            fn (array $examLine): array => ['item' => $examLine['item'], 'quantity' => $examLine['line']->quantity],
            $examLines,
        ));
        $pages = $this->pages($order, $examLines);
        $samples = [];

        foreach ($plan->tubes as $tube) {
            $sample = $order->samples()->create([
                'lab_no' => $this->labNumber->next($at),
                'department_id' => $tube->departmentId,
                'sample_type_id' => $tube->sampleTypeId,
                'tube_item_id' => $tube->tubeItemId,
                'sequence' => $tube->sequence,
                'own_tube' => $tube->ownTube,
                'status' => LabSampleStatus::NotCollected,
            ]);

            foreach ($tube->collections as $collection) {
                $order->tests()->create([
                    'billing_item_id' => $examLines[$collection->lineIndex]['line']->billingItemId,
                    'test_item_id' => $collection->billedItem->id,
                    'part_item_id' => $collection->part->id,
                    'lab_sample_id' => $sample->id,
                    'lab_report_id' => $pages[$collection->lineIndex]?->id,
                    'status' => LabTestStatus::Active,
                ]);
            }

            $samples[] = $sample;
        }

        return $samples;
    }

    /**
     * Each exam line's page (null for No Report), by line index.
     *
     * @param  list<array{line: IssuedInvoiceLine, item: TestItem}>  $examLines
     * @return array<int, LabReport|null>
     */
    private function pages(LabOrder $order, array $examLines): array
    {
        /** @var Collection<int, LabReport> $existing */
        $existing = $order->reports()->get();
        $groupPages = $existing
            ->filter(fn (LabReport $report): bool => $report->status === LabReportStatus::Open && $report->report_group_id !== null)
            ->keyBy('report_group_id')
            ->all();
        $position = (int) $existing->max('position');
        $pages = [];

        foreach ($examLines as $index => ['item' => $item]) {
            $pages[$index] = match ($item->report_type) {
                ReportType::None => null,
                ReportType::Single => $order->reports()->create(['position' => ++$position, 'status' => LabReportStatus::Open]),
                ReportType::Group => $groupPages[$item->report_group_id] ??= $order->reports()->create([
                    'report_group_id' => $item->report_group_id,
                    'report_header' => $item->reportGroup === null ? null : ($item->reportGroup->report_header ?? $item->reportGroup->name),
                    'position' => ++$position,
                    'status' => LabReportStatus::Open,
                ]),
            };
        }

        return $pages;
    }
}

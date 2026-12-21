<?php

namespace Modules\Lab\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Lab\Enums\LabAuditAction;
use Modules\Lab\Enums\LabOrderStatus;
use Modules\Lab\Enums\LabReportStatus;
use Modules\Lab\Enums\LabSampleStatus;
use Modules\Lab\Enums\LabTestStatus;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Models\LabReport;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Exceptions\InvoiceTestTaken;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Exam Cancel or Order Cancel on a bill: the tests of its cancelled lines leave their tubes and pages. A tube or page
 * left with no test is cancelled, and so is the order once none is left. Refused when one of those tubes was collected
 * meanwhile (Shared billing asked first, outside this lock).
 */
final class CancelLabTestsForInvoice
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  list<int>  $billingItemIds
     *
     * @throws InvoiceTestTaken rolls the cancel back
     */
    public function handle(User $actor, int $billingId, array $billingItemIds): void
    {
        DB::transaction(function () use ($actor, $billingId, $billingItemIds): void {
            $order = LabOrder::query()->where('billing_id', $billingId)->lockForUpdate()->first();

            if ($order === null) {
                return;
            }

            $tests = $order->tests()
                ->whereIn('billing_item_id', $billingItemIds)
                ->where('status', LabTestStatus::Active)
                ->get();

            if ($tests->isEmpty()) {
                return;
            }

            $sampleIds = $tests->pluck('lab_sample_id')->unique()->values()->all();
            $samples = LabSample::query()->whereKey($sampleIds)->lockForUpdate()->get();

            if ($samples->contains(fn (LabSample $sample): bool => $sample->status === LabSampleStatus::Collected)) {
                throw new InvoiceTestTaken(TestType::Lab);
            }

            LabTest::query()->whereKey($tests->modelKeys())->update(['status' => LabTestStatus::Cancelled]);
            $emptySamples = LabSample::query()->whereKey($sampleIds)->whereDoesntHave('tests', $this->active(...))->pluck('lab_no')->all();
            LabSample::query()->whereIn('lab_no', $emptySamples)->update(['status' => LabSampleStatus::Cancelled]);
            LabReport::query()
                ->whereKey($tests->pluck('lab_report_id')->filter()->unique()->values()->all())
                ->whereDoesntHave('tests', $this->active(...))
                ->update(['status' => LabReportStatus::Cancelled]);

            if (! $order->tests()->where('status', LabTestStatus::Active)->exists()) {
                $order->update(['status' => LabOrderStatus::Cancelled]);
            }

            $this->auditLogger->record(LabAuditAction::TestsCancelled, $order, newValues: [
                'billing_item_ids' => $billingItemIds,
                'cancelled_lab_nos' => $emptySamples,
                'status' => $order->status->value,
            ], actor: $actor);
        });
    }

    /**
     * @param  Builder<LabTest>  $query
     */
    private function active(Builder $query): void
    {
        $query->where('status', LabTestStatus::Active);
    }
}

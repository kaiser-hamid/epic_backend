<?php

namespace Modules\Lab\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Lab\Enums\LabAuditAction;
use Modules\Lab\Enums\LabOrderStatus;
use Modules\Lab\Exceptions\LabNumbersExhausted;
use Modules\Lab\Models\LabOrder;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Services\LabOrderWriter;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\IssuedInvoice;
use Modules\Shared\Billing\Data\IssuedInvoiceLine;

/**
 * Exam Add on a bill: its added exams get new tubes (Add Vacuette billed them apart from the bill's first tubes) and
 * join the open report page of their group. A bill that had no lab exam opens its order now.
 */
final class AddLabTestsForInvoice
{
    public function __construct(
        private readonly LabOrderWriter $writer,
        private readonly OpenLabOrderForInvoice $openLabOrderForInvoice,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws LabNumbersExhausted rolls the Exam Add back
     */
    public function handle(User $actor, IssuedInvoice $invoice): void
    {
        DB::transaction(function () use ($actor, $invoice): void {
            $order = LabOrder::query()->where('billing_id', $invoice->billingId)->lockForUpdate()->first();

            if ($order === null) {
                $this->openLabOrderForInvoice->handle($actor, $invoice);

                return;
            }

            $examLines = $this->writer->examLines($invoice->lines);

            if ($examLines === []) {
                return;
            }

            $samples = $this->writer->add($order, $examLines, now());

            if ($order->status === LabOrderStatus::Cancelled) {
                $order->update(['status' => LabOrderStatus::Open]);
            }

            $this->auditLogger->record(LabAuditAction::TestsAdded, $order, newValues: [
                'billing_item_ids' => array_map(fn (IssuedInvoiceLine $line): int => $line->billingItemId, $invoice->lines),
                'lab_nos' => array_map(fn (LabSample $sample): string => $sample->lab_no, $samples),
            ], actor: $actor);
        });
    }
}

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

/**
 * Opens a bill's lab order inside the bill's transaction, like a Blood Bank case: every sample with its LAB No (the
 * later sequences' too), every report page and every test, from the bill's exam lines. A bill without one opens
 * nothing. Missing setup never stops a bill: an exam without a tube (the patient brings the sample) gets its own LAB
 * No, one without a report group its own page. Opening twice returns the order already open.
 */
final class OpenLabOrderForInvoice
{
    public function __construct(
        private readonly LabOrderWriter $writer,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws LabNumbersExhausted rolls the bill back
     */
    public function handle(User $actor, IssuedInvoice $invoice): ?LabOrder
    {
        return DB::transaction(function () use ($actor, $invoice): ?LabOrder {
            $existing = LabOrder::query()->where('billing_id', $invoice->billingId)->first();

            if ($existing !== null) {
                return $existing;
            }

            $examLines = $this->writer->examLines($invoice->lines);

            if ($examLines === []) {
                return null;
            }

            $order = LabOrder::create([
                'billing_id' => $invoice->billingId,
                'branch_id' => $invoice->branchId,
                'patient_master_id' => $invoice->patientId,
                'status' => LabOrderStatus::Open,
                'created_by' => $actor->id,
            ]);
            $samples = $this->writer->add($order, $examLines, now());

            $this->auditLogger->record(LabAuditAction::OrderOpened, $order, newValues: [
                ...$order->only(['billing_id', 'patient_master_id']),
                'invoice_no' => $invoice->invoiceNo,
                'lab_nos' => array_map(fn (LabSample $sample): string => $sample->lab_no, $samples),
            ], actor: $actor);

            return $order;
        });
    }
}

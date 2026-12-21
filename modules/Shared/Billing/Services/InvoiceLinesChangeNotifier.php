<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Support\Collection;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\InvoiceLinesChangeHandler;
use Modules\Shared\Billing\Data\IssuedInvoice;
use Modules\Shared\Billing\Data\IssuedInvoiceLine;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;

/**
 * Tells the modules whose records follow their bill line by line (`InvoiceLinesChangeHandler`, Lab) about lines added
 * to or taken off an issued bill, each given only its own test types' lines. Runs inside the caller's transaction.
 */
final class InvoiceLinesChangeNotifier
{
    /**
     * @param  iterable<InvoiceLinesChangeHandler>  $handlers
     */
    public function __construct(private readonly iterable $handlers) {}

    /**
     * Exam Add.
     *
     * @param  Collection<int, BillingItem>|list<BillingItem>  $added
     */
    public function added(User $actor, Billing $billing, Collection|array $added): void
    {
        foreach ($this->handlers as $handler) {
            $lines = $this->linesOf($handler, $added);

            if ($lines === []) {
                continue;
            }

            $handler->added($actor, new IssuedInvoice(
                billingId: $billing->id,
                invoiceNo: $billing->invoice_no,
                branchId: $billing->branch_id,
                patientId: $billing->patient_master_id,
                patientNo: $billing->patient()->value('patient_no'),
                amount: $billing->amount,
                billedAt: $billing->billed_at->toImmutable(),
                lines: array_map(
                    fn (BillingItem $item): IssuedInvoiceLine => new IssuedInvoiceLine($item->id, $item->test_item_id, $item->quantity),
                    $lines,
                ),
            ));
        }
    }

    /**
     * Exam Cancel (the lines taken off) or Order Cancel (the bill's active lines).
     *
     * @param  Collection<int, BillingItem>|list<BillingItem>  $cancelled
     */
    public function cancelled(User $actor, int $billingId, Collection|array $cancelled): void
    {
        foreach ($this->handlers as $handler) {
            $lines = $this->linesOf($handler, $cancelled);

            if ($lines !== []) {
                $handler->cancelled($actor, $billingId, array_map(fn (BillingItem $item): int => $item->id, $lines));
            }
        }
    }

    /**
     * @param  Collection<int, BillingItem>|list<BillingItem>  $items
     * @return list<BillingItem>
     */
    private function linesOf(InvoiceLinesChangeHandler $handler, Collection|array $items): array
    {
        $testTypes = $handler->testTypes();

        return array_values(array_filter(
            Collection::make($items)->all(),
            fn (BillingItem $item): bool => in_array($item->test_type, $testTypes, true),
        ));
    }
}

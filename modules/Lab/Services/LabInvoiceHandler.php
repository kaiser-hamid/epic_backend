<?php

namespace Modules\Lab\Services;

use Modules\Lab\Actions\AddLabTestsForInvoice;
use Modules\Lab\Actions\CancelLabTestsForInvoice;
use Modules\Lab\Actions\OpenLabOrderForInvoice;
use Modules\Lab\Enums\LabPermission;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\InvoiceLinesChangeHandler;
use Modules\Shared\Billing\Contracts\InvoiceTestTypeHandler;
use Modules\Shared\Billing\Data\IssuedInvoice;
use Modules\Shared\Branch\Contracts\BranchModules;
use Modules\Shared\TestCatalog\Enums\TestType;
use Spatie\LaravelData\Data;

/**
 * A bill's Lab and Outsourcing exams (both collected on the Lab Copy) open its lab order with the bill, and Exam Add
 * and Exam / Order Cancel keep it in step. A branch whose lab still runs on the vendor system (Lab not among its
 * modules) opens nothing and is never refused, so branches move over one at a time.
 */
final class LabInvoiceHandler implements InvoiceLinesChangeHandler, InvoiceTestTypeHandler
{
    public function __construct(
        private readonly OpenLabOrderForInvoice $openLabOrderForInvoice,
        private readonly AddLabTestsForInvoice $addLabTestsForInvoice,
        private readonly CancelLabTestsForInvoice $cancelLabTestsForInvoice,
        private readonly BranchModules $branchModules,
    ) {}

    public function testTypes(): array
    {
        return [TestType::Lab, TestType::Outsourcing];
    }

    /**
     * Lab takes no fields with a bill.
     */
    public function validateDetails(?array $details): ?Data
    {
        return null;
    }

    public function issued(User $actor, IssuedInvoice $invoice, ?Data $details): void
    {
        if ($this->runsLab($invoice->branchId)) {
            $this->openLabOrderForInvoice->handle($actor, $invoice);
        }
    }

    public function added(User $actor, IssuedInvoice $invoice): void
    {
        if ($this->runsLab($invoice->branchId)) {
            $this->addLabTestsForInvoice->handle($actor, $invoice);
        }
    }

    public function cancelled(User $actor, int $billingId, array $billingItemIds): void
    {
        $this->cancelLabTestsForInvoice->handle($actor, $billingId, $billingItemIds);
    }

    private function runsLab(int $branchId): bool
    {
        return $this->branchModules->isEnabled($branchId, LabPermission::MODULE);
    }
}

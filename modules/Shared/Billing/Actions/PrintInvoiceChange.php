<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\PrintInvoiceData;
use Modules\Shared\Billing\Enums\BillingPrintDocumentType;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Services\InvoicePrintBuilder;
use Modules\Shared\Printing\Contracts\PrintLogger;
use Modules\Shared\Printing\Data\PdfDocument;
use Modules\Shared\Printing\Exceptions\ReprintReasonRequired;

/**
 * Prints what a change hands over: the bill's updated Customer Copy (same invoice no, every active line and payment);
 * after an Exam Add, then the Lab and Non-Lab Copies of the lines that add put on the bill only (a Post Order Discount
 * prints the Customer Copy alone). The first print of the change is an "Original Copy"; a later one is a "Duplicate
 * Copy" and needs a reason. Logged per change.
 */
final class PrintInvoiceChange
{
    public function __construct(
        private readonly PrintLogger $printLogger,
        private readonly InvoicePrintBuilder $builder,
    ) {}

    /**
     * @throws ReprintReasonRequired
     */
    public function handle(User $actor, BillingChange $change, PrintInvoiceData $data): PdfDocument
    {
        return DB::transaction(function () use ($actor, $change, $data): PdfDocument {
            $printLog = $this->printLogger->record(BillingPrintDocumentType::ChangeCopy, $change, $actor, $data->reprintReason);

            return $change->kind === InvoiceChangeKind::ItemsAdded
                ? $this->builder->build($change->billing, isDuplicate: $printLog->is_reprint, addedInChangeId: $change->id)
                : $this->builder->build($change->billing, isDuplicate: $printLog->is_reprint, customerCopyOnly: true);
        });
    }
}

<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\PrintInvoiceData;
use Modules\Shared\Billing\Enums\BillingPrintDocumentType;
use Modules\Shared\Billing\Models\BillingPayment;
use Modules\Shared\Billing\Services\InvoicePrintBuilder;
use Modules\Shared\Printing\Contracts\PrintLogger;
use Modules\Shared\Printing\Data\PdfDocument;
use Modules\Shared\Printing\Exceptions\ReprintReasonRequired;

/**
 * Prints the receipt of one payment: the bill's updated Customer Copy (no Lab or Non-Lab Copies), same invoice no,
 * listing every collection so far. The first print of that payment is an "Original Copy"; a later one is a
 * "Duplicate Copy" and needs a reason. Logged per payment, apart from the bill's own print. The PDF is rendered
 * inside the transaction, so a failed render logs nothing.
 */
final class PrintInvoicePayment
{
    public function __construct(
        private readonly PrintLogger $printLogger,
        private readonly InvoicePrintBuilder $builder,
    ) {}

    /**
     * @throws ReprintReasonRequired
     */
    public function handle(User $actor, BillingPayment $payment, PrintInvoiceData $data): PdfDocument
    {
        return DB::transaction(function () use ($actor, $payment, $data): PdfDocument {
            $printLog = $this->printLogger->record(BillingPrintDocumentType::PaymentCopy, $payment, $actor, $data->reprintReason);

            return $this->builder->build($payment->billing, isDuplicate: $printLog->is_reprint, customerCopyOnly: true);
        });
    }
}

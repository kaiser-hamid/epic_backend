<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\InvoiceCopiesData;
use Modules\Shared\Billing\Data\PrintInvoiceData;
use Modules\Shared\Billing\Enums\BillingPrintDocumentType;
use Modules\Shared\Billing\Exceptions\OnlinePaymentIncomplete;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Services\InvoicePrintBuilder;
use Modules\Shared\Printing\Contracts\PrintLogger;
use Modules\Shared\Printing\Data\PdfDocument;
use Modules\Shared\Printing\Exceptions\ReprintReasonRequired;

/**
 * Prints a bill (Customer Copy, a Lab Copy, and a Non-Lab Copy per non-lab department) and logs the print. The first print is the
 * "Original Copy"; every later one is a "Duplicate Copy" and needs a reason. The PDF is rendered inside the
 * transaction, so a failed render logs nothing. An online bill prints only once fully paid; only cash bills
 * print with a due.
 */
final class PrintInvoice
{
    public function __construct(
        private readonly PrintLogger $printLogger,
        private readonly InvoicePrintBuilder $builder,
    ) {}

    /**
     * @throws OnlinePaymentIncomplete
     * @throws ReprintReasonRequired
     * @throws ValidationException when a copy is not on this bill
     */
    public function handle(User $actor, Billing $billing, PrintInvoiceData $data, InvoiceCopiesData $copies): PdfDocument
    {
        if (! $billing->isPrintable()) {
            throw new OnlinePaymentIncomplete($billing->paid_amount, $billing->linkAmount() - $billing->paid_amount);
        }

        $this->builder->ensureCopies($billing, $copies->copies);

        return DB::transaction(function () use ($actor, $billing, $data, $copies): PdfDocument {
            $printLog = $this->printLogger->record(BillingPrintDocumentType::Invoice, $billing, $actor, $data->reprintReason);

            return $this->builder->build($billing, isDuplicate: $printLog->is_reprint, only: $copies->copies);
        });
    }
}

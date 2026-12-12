<?php

namespace Modules\Shared\Billing\Queries;

use Modules\Shared\Billing\Data\FindInvoiceData;
use Modules\Shared\Billing\Exceptions\InvoiceNotFound;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Branch\Contracts\CurrentBranch;

/**
 * The bill a post-order form scans or types by invoice no: the session branch's only (another branch's bill is not
 * found), with what its screens show and its history.
 */
final class FindInvoiceByNumber
{
    public function __construct(
        private readonly CurrentBranch $currentBranch,
        private readonly ShowInvoice $showInvoice,
    ) {}

    /**
     * @throws InvoiceNotFound
     */
    public function get(FindInvoiceData $data): Billing
    {
        $billing = Billing::query()
            ->where('branch_id', $this->currentBranch->id())
            ->where('invoice_no', trim($data->invoiceNo))
            ->first() ?? throw new InvoiceNotFound;

        return $this->showInvoice->withHistory($billing);
    }
}

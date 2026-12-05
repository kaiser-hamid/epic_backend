<?php

namespace Modules\Shared\Billing\Actions;

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\RejectInvoiceDiscountData;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Exceptions\DiscountAlreadyDecided;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Billing\Services\InvoiceDiscountRepricer;

/**
 * The cash in-charge rejects a bill's pending discount, with a reason: the discount comes off, the bill is repriced
 * (`InvoiceDiscountRepricer`) and the difference becomes due. The decision is final.
 */
final class RejectInvoiceDiscount
{
    public function __construct(
        private readonly InvoiceDiscountRepricer $repricer,
        private readonly ShowInvoice $showInvoice,
    ) {}

    /**
     * @throws DiscountAlreadyDecided
     */
    public function handle(User $actor, Billing $billing, RejectInvoiceDiscountData $data): Billing
    {
        $this->repricer->decide($actor, $billing->id, DiscountApprovalStatus::Rejected, 0, $data->remark);

        return $this->showInvoice->get($billing->refresh());
    }
}

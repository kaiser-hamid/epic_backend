<?php

namespace Modules\Shared\Billing\Actions;

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\ApproveInvoiceDiscountData;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Exceptions\DiscountAlreadyDecided;
use Modules\Shared\Billing\Exceptions\DiscountExceedsDue;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Billing\Services\InvoiceCalculator;
use Modules\Shared\Billing\Services\InvoiceDiscountRepricer;

/**
 * The cash in-charge approves a bill's pending discount, as requested or changed (smaller, or larger by at most the
 * due). The policy stays; the bill is repriced (`InvoiceDiscountRepricer`). The decision is final.
 */
final class ApproveInvoiceDiscount
{
    public function __construct(
        private readonly InvoiceDiscountRepricer $repricer,
        private readonly InvoiceCalculator $calculator,
        private readonly ShowInvoice $showInvoice,
    ) {}

    /**
     * @throws DiscountAlreadyDecided
     * @throws DiscountExceedsDue
     */
    public function handle(User $actor, Billing $billing, ApproveInvoiceDiscountData $data): Billing
    {
        $billing->loadMissing('discount');

        if (! $billing->hasPendingDiscount()) {
            throw new DiscountAlreadyDecided;
        }

        $amount = match (true) {
            $data->amount !== null => $data->amount,
            $data->rateBp !== null => $this->calculator->percentOf($billing->loadMissing('items')->discountLimits()['base_amount'], $data->rateBp),
            default => $billing->discount->requested_amount,
        };

        $this->repricer->decide($actor, $billing->id, DiscountApprovalStatus::Approved, $amount, $data->remark);

        return $this->showInvoice->get($billing->refresh());
    }
}

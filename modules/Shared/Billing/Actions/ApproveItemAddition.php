<?php

namespace Modules\Shared\Billing\Actions;

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\ApproveInvoiceDiscountData;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Exceptions\DiscountAlreadyDecided;
use Modules\Shared\Billing\Exceptions\DiscountExceedsDue;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Billing\Services\InvoiceCalculator;
use Modules\Shared\Billing\Services\ItemAdditionDiscountDecider;

/**
 * Approves the discount an Exam Add asked for on its new lines: as requested, or the amount or % (of those lines) the
 * cash in-charge typed instead.
 */
final class ApproveItemAddition
{
    public function __construct(
        private readonly ItemAdditionDiscountDecider $decider,
        private readonly InvoiceCalculator $calculator,
        private readonly ShowInvoice $showInvoice,
    ) {}

    /**
     * @throws DiscountAlreadyDecided
     * @throws DiscountExceedsDue
     */
    public function handle(User $actor, Billing $billing, BillingChange $change, ApproveInvoiceDiscountData $data): Billing
    {
        if (! $change->isPending()) {
            throw new DiscountAlreadyDecided;
        }

        $amount = match (true) {
            $data->amount !== null => $data->amount,
            $data->rateBp !== null => $this->calculator->percentOf(
                $billing->loadMissing('items')->additionDiscountLimits($change->id)['base_amount'],
                $data->rateBp,
            ),
            default => (int) $change->requested_discount_amount,
        };

        $this->decider->decide($actor, $change->id, DiscountApprovalStatus::Approved, $amount, $data->remark);

        return $this->showInvoice->withHistory($billing->refresh());
    }
}

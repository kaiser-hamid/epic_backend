<?php

namespace Modules\Shared\Billing\Actions;

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\RejectInvoiceDiscountData;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Exceptions\DiscountAlreadyDecided;
use Modules\Shared\Billing\Exceptions\DiscountExceedsDue;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Billing\Services\ItemAdditionDiscountDecider;

/**
 * Rejects the discount an Exam Add asked for: its new lines are billed at full price (the remark is required). What
 * the patient now owes for them stays due.
 */
final class RejectItemAddition
{
    public function __construct(
        private readonly ItemAdditionDiscountDecider $decider,
        private readonly ShowInvoice $showInvoice,
    ) {}

    /**
     * @throws DiscountAlreadyDecided
     * @throws DiscountExceedsDue
     */
    public function handle(User $actor, Billing $billing, BillingChange $change, RejectInvoiceDiscountData $data): Billing
    {
        $this->decider->decide($actor, $change->id, DiscountApprovalStatus::Rejected, 0, $data->remark);

        return $this->showInvoice->withHistory($billing->refresh());
    }
}

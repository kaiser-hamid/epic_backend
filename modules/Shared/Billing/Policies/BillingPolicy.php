<?php

namespace Modules\Shared\Billing\Policies;

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingChange;
use Modules\Shared\Billing\Models\BillingPayment;
use Modules\Shared\Rbac\Contracts\AccessChecker;
use Modules\Shared\Rbac\Enums\SharedPermission;

/**
 * An invoice is visible only from the branch that issued it.
 */
final class BillingPolicy
{
    public function __construct(private readonly AccessChecker $accessChecker) {}

    public function view(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingView, $billing->branch_id);
    }

    /**
     * See the bill's Customer Copy: whoever may view the bill, and the approver who may decide its discount (the
     * discount approvals list opens it).
     */
    public function viewCustomerCopy(User $user, Billing $billing): bool
    {
        return $this->view($user, $billing) || $this->decideDiscount($user, $billing);
    }

    public function print(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingPrint, $billing->branch_id);
    }

    /**
     * Print a payment's receipt (the updated Customer Copy): whoever may print the bill, and whoever may take that kind
     * of payment (Due Collection, Refund Only), so the counter can always hand over the receipt of what it just did.
     */
    public function printPayment(User $user, Billing $billing, BillingPayment $payment): bool
    {
        $permission = match ($payment->kind) {
            BillingPaymentKind::DueCollection => SharedPermission::BillingDueCollect,
            BillingPaymentKind::Refund => SharedPermission::BillingRefund,
            BillingPaymentKind::Initial => null,
        };

        return $this->print($user, $billing)
            || ($permission !== null && $this->accessChecker->allowsOnRecord($user, $permission, $billing->branch_id));
    }

    /**
     * Cancel a bill: staff granted `sh.billing.cancel` in the bill's branch. Whether the bill itself may be cancelled
     * is the Action's rule (`Billing::isCancellable()`).
     */
    public function cancel(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingCancel, $billing->branch_id);
    }

    /**
     * Post Order Exam Add (its quote and Add Vacuette too): staff granted `sh.billing.item.add` in the bill's branch.
     */
    public function addItems(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingItemAdd, $billing->branch_id);
    }

    /**
     * Post Order Discount (its quote too): staff granted `sh.billing.discount.change` in the bill's branch.
     */
    public function changeDiscount(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingDiscountChange, $billing->branch_id);
    }

    /**
     * Print what an Exam Add or a Post Order Discount hands over: whoever may print the bill, and whoever may make that
     * change, so the counter can always print the copies of the change it just saved.
     */
    public function printChange(User $user, Billing $billing, BillingChange $change): bool
    {
        return match ($change->kind) {
            InvoiceChangeKind::ItemsAdded => $this->print($user, $billing) || $this->addItems($user, $billing),
            InvoiceChangeKind::DiscountChanged => $this->print($user, $billing) || $this->changeDiscount($user, $billing),
            default => false,
        };
    }

    /**
     * Decide the discount on an Exam Add's new lines: staff granted `sh.billing.item.add.approve` in the bill's branch.
     */
    public function decideItemAddition(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingItemAddApprove, $billing->branch_id);
    }

    /**
     * Post Order Exam Cancel: staff granted `sh.billing.item.cancel` in the bill's branch.
     */
    public function cancelItems(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingItemCancel, $billing->branch_id);
    }

    /**
     * Order Update (remarks, marketing staff reference, proxy exam names): staff granted `sh.billing.update` in the
     * bill's branch. Whether the bill may still change is the Action's rule.
     */
    public function update(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingUpdate, $billing->branch_id);
    }

    /**
     * Post Order Referral Change: staff granted `sh.billing.referral.change` in the bill's branch.
     */
    public function changeReferral(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingReferralChange, $billing->branch_id);
    }

    /**
     * Due Collection: staff granted `sh.billing.due.collect` in the bill's branch. How much may be taken is the
     * Action's rule.
     */
    public function collectDue(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingDueCollect, $billing->branch_id);
    }

    /**
     * Refund Only: staff granted `sh.billing.refund` in the bill's branch. How much may be paid back is the Action's
     * rule.
     */
    public function refund(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingRefund, $billing->branch_id);
    }

    /**
     * Open the Refunded list: staff who may see either of its tabs in the session's branch. Which tab is the query's
     * rule (`ListRefunds`).
     */
    public function viewRefunds(User $user): bool
    {
        return $this->accessChecker->allows($user, SharedPermission::BillingRefundDueView)
            || $this->accessChecker->allows($user, SharedPermission::BillingRefundDoneView);
    }

    /**
     * Approve, change or reject the bill's discount: staff granted the permission of its approval
     * (`DiscountApproval::permission()`) in the bill's branch. Whether the discount still waits is the Action's rule.
     */
    public function decideDiscount(User $user, Billing $billing): bool
    {
        $approval = $billing->loadMissing('discount')->discount?->approval;

        return $approval !== null && $this->accessChecker->allowsOnRecord($user, $approval->permission(), $billing->branch_id);
    }

    /**
     * Open the discount approval list: staff holding any approval permission in the session's branch.
     */
    public function viewDiscountApprovals(User $user): bool
    {
        foreach (DiscountApproval::cases() as $approval) {
            if ($this->accessChecker->allows($user, $approval->permission())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Follow up an online bill's payment (refresh it, resend its link): the counter staff who bill.
     */
    public function collectPayment(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingCreate, $billing->branch_id);
    }
}

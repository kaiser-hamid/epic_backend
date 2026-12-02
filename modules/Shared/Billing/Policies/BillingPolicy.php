<?php

namespace Modules\Shared\Billing\Policies;

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\Billing;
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

    public function print(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingPrint, $billing->branch_id);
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
     * Follow up an online bill's payment (refresh it, resend its link): the counter staff who bill.
     */
    public function collectPayment(User $user, Billing $billing): bool
    {
        return $this->accessChecker->allowsOnRecord($user, SharedPermission::BillingCreate, $billing->branch_id);
    }
}

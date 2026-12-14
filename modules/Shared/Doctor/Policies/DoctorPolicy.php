<?php

namespace Modules\Shared\Doctor\Policies;

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Rbac\Contracts\AccessChecker;
use Modules\Shared\Rbac\Enums\SharedPermission;

/**
 * Doctors are reference data shared by all branches; the permission is checked in the session's branch.
 */
final class DoctorPolicy
{
    public function __construct(private readonly AccessChecker $accessChecker) {}

    /**
     * Doctor administrators, and the counter staff who bill or change a bill's referral (a referring doctor missing
     * from the list is added from the form).
     */
    public function create(User $user): bool
    {
        return $this->accessChecker->allows($user, SharedPermission::DoctorCreate)
            || $this->accessChecker->allows($user, SharedPermission::BillingCreate)
            || $this->accessChecker->allows($user, SharedPermission::BillingReferralChange);
    }
}

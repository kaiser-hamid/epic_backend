<?php

namespace Modules\Lab\Policies;

use Modules\Lab\Enums\LabPermission;
use Modules\Lab\Models\LabSample;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Rbac\Contracts\AccessChecker;

final class LabSamplePolicy
{
    public function __construct(private readonly AccessChecker $accessChecker) {}

    /**
     * Split, in the branch of the tube's bill.
     */
    public function split(User $user, LabSample $sample): bool
    {
        return $this->accessChecker->allowsOnRecord($user, LabPermission::SampleSplit, $sample->order->branch_id);
    }
}

<?php

namespace Modules\Lab\Policies;

use Modules\Lab\Enums\LabPermission;
use Modules\Lab\Models\LabOrder;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Rbac\Contracts\AccessChecker;

/**
 * A bill's tubes are worked on in the bill's branch, by staff granted the permission there.
 */
final class LabOrderPolicy
{
    public function __construct(private readonly AccessChecker $accessChecker) {}

    public function collectSamples(User $user, LabOrder $order): bool
    {
        return $this->accessChecker->allowsOnRecord($user, LabPermission::SampleCollect, $order->branch_id);
    }

    public function splitSamples(User $user, LabOrder $order): bool
    {
        return $this->accessChecker->allowsOnRecord($user, LabPermission::SampleSplit, $order->branch_id);
    }

    public function printSampleLabels(User $user, LabOrder $order): bool
    {
        return $this->accessChecker->allowsOnRecord($user, LabPermission::SampleLabelPrint, $order->branch_id);
    }
}

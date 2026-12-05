<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Data\LookupDiscountMemberData;
use Modules\Shared\Billing\Exceptions\DiscountMemberNotFound;
use Modules\Shared\Billing\Models\DiscountMember;
use Modules\Shared\Billing\Models\DiscountPolicy;

/**
 * The active member of the policy's list with the typed code (case and surrounding spaces ignored), so the bill form
 * fills the name. Saving the bill checks the code again.
 */
final class LookupDiscountMember
{
    /**
     * @throws ValidationException when the policy is not an active one with a list
     * @throws DiscountMemberNotFound (404)
     */
    public function get(LookupDiscountMemberData $data): DiscountMember
    {
        $list = DiscountPolicy::query()->where('is_active', true)->find($data->discountPolicyId)->member_list
            ?? throw ValidationException::withMessages(['discount_policy_id' => 'This discount takes no code.']);

        return DiscountMember::findActive($list, $data->code) ?? throw new DiscountMemberNotFound($list, 404);
    }
}

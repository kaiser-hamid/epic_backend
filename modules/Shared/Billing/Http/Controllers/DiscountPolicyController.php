<?php

namespace Modules\Shared\Billing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Billing\Actions\UpdateDiscountPolicy;
use Modules\Shared\Billing\Data\DiscountPolicyData;
use Modules\Shared\Billing\Http\Resources\DiscountPolicyResource;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Billing\Queries\ListDiscountPolicies;

/**
 * Marketing > Discount Policies (`/api/billing/discount-policies`): the discount table and Edit (rates and status).
 * Policies are seeded (the code relies on their codes), so none is added or deleted here.
 */
final class DiscountPolicyController
{
    public function __construct(
        private readonly ListDiscountPolicies $listDiscountPolicies,
        private readonly UpdateDiscountPolicy $updateDiscountPolicy,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return DiscountPolicyResource::collection($this->listDiscountPolicies->get($request));
    }

    public function update(DiscountPolicy $discountPolicy, DiscountPolicyData $data): DiscountPolicyResource
    {
        return DiscountPolicyResource::make($this->updateDiscountPolicy->handle($discountPolicy, $data));
    }
}

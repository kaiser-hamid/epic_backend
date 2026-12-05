<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Data\DiscountReferenceEntry;
use Modules\Shared\Billing\Data\LookupDiscountReferencesData;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Billing\Services\DiscountReferenceDirectory;

/**
 * The active records of the policy's reference type whose code or name contains the search, for the bill form to pick
 * from (`DiscountReferenceDirectory`). Saving the bill checks the picked id again.
 */
final class LookupDiscountReferences
{
    public function __construct(private readonly DiscountReferenceDirectory $directory) {}

    /**
     * @return list<DiscountReferenceEntry>
     *
     * @throws ValidationException when the policy is not an active one with a reference
     */
    public function get(LookupDiscountReferencesData $data): array
    {
        $type = DiscountPolicy::query()->where('is_active', true)->find($data->discountPolicyId)->reference_type
            ?? throw ValidationException::withMessages(['discount_policy_id' => 'This discount takes no reference.']);

        return $this->directory->search($type, $data->search);
    }
}

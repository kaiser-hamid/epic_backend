<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Billing\Data\DiscountPolicyData;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Billing\Queries\ListPatientTypes;

/**
 * Marketing > Discount Policies: edits a policy's rates and status; everything else about a policy is seeded. Bills
 * already saved keep the snapshot of the policy they used; the bill form sees the change at once (`ListPatientTypes`
 * cache cleared).
 *
 * - A custom policy has no rates: the cashier types the discount on the bill.
 * - General Patient (`DiscountPolicy::GENERAL`) is the default a General bill falls back to, so it stays active.
 */
final class UpdateDiscountPolicy
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ListPatientTypes $patientTypes,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(DiscountPolicy $policy, DiscountPolicyData $data): DiscountPolicy
    {
        $rates = $data->rateColumns();
        $this->ensureAllowed($policy, $data, $rates);

        $policy = DB::transaction(function () use ($policy, $data, $rates): DiscountPolicy {
            $policy = DiscountPolicy::query()->lockForUpdate()->findOrFail($policy->id);
            $policy->fill([...$rates, 'is_active' => $data->isActive]);
            $changes = array_keys($policy->getDirty());

            if ($changes !== []) {
                $original = Arr::only($policy->getRawOriginal(), $changes);
                $policy->save();
                $this->auditLogger->record(AuditAction::DiscountPolicyUpdated, $policy, $original, Arr::only($policy->getAttributes(), $changes));
            }

            return $policy;
        });

        $this->patientTypes->forget();

        return $policy;
    }

    /**
     * @param  array<string, int|null>  $rates
     *
     * @throws ValidationException
     */
    private function ensureAllowed(DiscountPolicy $policy, DiscountPolicyData $data, array $rates): void
    {
        $errors = [];

        if ($policy->is_custom && array_filter($rates) !== []) {
            $errors['rates'] = 'A custom policy has no rates: the cashier types the discount on the bill.';
        }

        if ($policy->code === DiscountPolicy::GENERAL && ! $data->isActive) {
            $errors['is_active'] = 'General Patient is the default policy and stays active.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}

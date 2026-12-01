<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Collection;
use Modules\Shared\Billing\Data\PatientTypeOption;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Models\DiscountPolicy;

/**
 * Every patient type a bill can be raised under, in dropdown order, each with the active discount policies staff
 * may pick from (in discount table order).
 *
 * The bill form loads this on every new bill, so the active policies' rows are cached for 10 minutes as plain
 * rows. Whatever writes discount policies (today only `DiscountPolicySeeder`) calls `forget()`. Pricing never reads
 * this cache: a bill is always priced from the live table.
 */
final class ListPatientTypes
{
    private const string CACHE_KEY = 'billing:active-discount-policies';

    private const int CACHE_SECONDS = 600;

    public function __construct(private readonly Repository $cache) {}

    /**
     * @return list<PatientTypeOption>
     */
    public function get(): array
    {
        /** @var Collection<string, Collection<int, DiscountPolicy>> $policies */
        $policies = DiscountPolicy::hydrate($this->activePolicyRows())
            ->groupBy(fn (DiscountPolicy $policy): string => $policy->patient_type->value);

        return array_map(fn (PatientType $patientType): PatientTypeOption => new PatientTypeOption(
            $patientType,
            $policies->get($patientType->value, new Collection)->values()->all(),
        ), PatientType::cases());
    }

    public function forget(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activePolicyRows(): array
    {
        return $this->cache->remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => DiscountPolicy::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => (array) $row)
            ->all());
    }
}

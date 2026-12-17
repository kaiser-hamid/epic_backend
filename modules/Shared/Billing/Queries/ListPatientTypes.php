<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Collection;
use Modules\Shared\Billing\Data\PatientTypeOption;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Billing\Models\PatientTypeSetting;

/**
 * Every patient type the bill form may pick (not the internal Health Package) in dropdown order (`sh_patient_types`), whether it may be picked, and the active discount
 * policies staff may pick from under an enabled type (in discount table order). A type missing from the table is
 * listed last, disabled.
 *
 * The bill form loads this on every new bill, so the rows are cached for 10 minutes as plain rows. Whatever writes
 * patient types or discount policies (`DiscountPolicySeeder`, `UpdateDiscountPolicy`) calls `forget()`. Pricing never reads this
 * cache: a bill is always priced from the live tables.
 */
final class ListPatientTypes
{
    private const string CACHE_KEY = 'billing:patient-types-and-policies';

    private const int CACHE_SECONDS = 600;

    public function __construct(private readonly Repository $cache) {}

    /**
     * @return list<PatientTypeOption>
     */
    public function get(): array
    {
        ['types' => $typeRows, 'policies' => $policyRows] = $this->rows();

        /** @var Collection<string, Collection<int, DiscountPolicy>> $policies */
        $policies = DiscountPolicy::hydrate($policyRows)
            ->groupBy(fn (DiscountPolicy $policy): string => $policy->patient_type->value);
        $settings = PatientTypeSetting::hydrate($typeRows)->keyBy(fn (PatientTypeSetting $setting): string => $setting->code->value);

        $patientTypes = PatientType::selectable();
        usort($patientTypes, fn (PatientType $a, PatientType $b): int => ($settings->get($a->value)->sort_order ?? PHP_INT_MAX)
            <=> ($settings->get($b->value)->sort_order ?? PHP_INT_MAX));

        return array_map(function (PatientType $patientType) use ($settings, $policies): PatientTypeOption {
            $isActive = $settings->get($patientType->value)->is_active ?? false;

            return new PatientTypeOption(
                $patientType,
                $isActive,
                $isActive ? $policies->get($patientType->value, new Collection)->values()->all() : [],
            );
        }, $patientTypes);
    }

    public function forget(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }

    /**
     * @return array{types: list<array<string, mixed>>, policies: list<array<string, mixed>>}
     */
    private function rows(): array
    {
        return $this->cache->remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => [
            'types' => PatientTypeSetting::query()->toBase()->get()->map(fn (object $row): array => (array) $row)->all(),
            'policies' => DiscountPolicy::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->toBase()
                ->get()
                ->map(fn (object $row): array => (array) $row)
                ->all(),
        ]);
    }
}

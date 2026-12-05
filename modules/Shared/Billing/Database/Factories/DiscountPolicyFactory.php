<?php

namespace Modules\Shared\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Billing\Enums\DiscountApproval;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;

/**
 * A General Patient policy with no rates unless a state sets them.
 *
 * @extends Factory<DiscountPolicy>
 */
final class DiscountPolicyFactory extends Factory
{
    protected $model = DiscountPolicy::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->lexify('DP_????'),
            'name' => fake()->words(2, true),
            'patient_type' => PatientType::General,
            'is_active' => true,
        ];
    }

    public function ofType(PatientType $patientType): self
    {
        return $this->state(['patient_type' => $patientType]);
    }

    /**
     * @param  array<string, int>  $percents  discount group value => percent
     */
    public function percents(array $percents): self
    {
        $columns = [];

        foreach ($percents as $group => $percent) {
            $columns[DiscountGroup::from($group)->rateColumn()] = $percent * 100;
        }

        return $this->state($columns);
    }

    /**
     * The same percent on every discount group.
     */
    public function percent(int $percent): self
    {
        return $this->percents(array_fill_keys(array_map(fn (DiscountGroup $group): string => $group->value, DiscountGroup::cases()), $percent));
    }

    /**
     * The discount is typed on the bill (amount or %).
     */
    public function custom(): self
    {
        return $this->state(['is_custom' => true]);
    }

    public function withReference(DiscountReferenceType $type): self
    {
        return $this->state(['reference_type' => $type]);
    }

    public function needsApproval(DiscountApproval $approval): self
    {
        return $this->state(['approval' => $approval]);
    }
}

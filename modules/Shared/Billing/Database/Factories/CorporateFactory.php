<?php

namespace Modules\Shared\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Billing\Enums\CorporateScope;
use Modules\Shared\Billing\Models\Corporate;

/**
 * An active corporate client engaged for the discount unless a state says otherwise.
 *
 * @extends Factory<Corporate>
 */
final class CorporateFactory extends Factory
{
    protected $model = Corporate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->numerify('COR####'),
            'name' => fake()->company().' Ltd.',
            'scope' => CorporateScope::Discount,
            'is_active' => true,
        ];
    }

    /**
     * Engaged for the pre-health checkup only, with an address (the checkup patients').
     */
    public function checkup(): self
    {
        return $this->state(['scope' => CorporateScope::PreHealthCheckup, 'address' => fake()->address()]);
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }
}

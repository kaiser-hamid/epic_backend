<?php

namespace Modules\Shared\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Billing\Models\Corporate;

/**
 * An active corporate client unless a state says otherwise.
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
            'is_active' => true,
        ];
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }
}

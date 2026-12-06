<?php

namespace Modules\Shared\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Billing\Models\SisterConcern;

/**
 * An active EPIC sister concern unless a state says otherwise.
 *
 * @extends Factory<SisterConcern>
 */
final class SisterConcernFactory extends Factory
{
    protected $model = SisterConcern::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->numerify('SCN####'),
            'name' => 'Epic '.fake()->company(),
            'is_active' => true,
        ];
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }
}

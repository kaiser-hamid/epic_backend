<?php

namespace Modules\Shared\TestCatalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\TestCatalog\Models\CollectionTime;

/**
 * A draw 2 hours after the first one unless a state says otherwise.
 *
 * @extends Factory<CollectionTime>
 */
final class CollectionTimeFactory extends Factory
{
    protected $model = CollectionTime::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'minutes_after' => 120,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}

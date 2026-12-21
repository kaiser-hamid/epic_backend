<?php

namespace Modules\Shared\TestCatalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\TestCatalog\Models\SampleType;

/**
 * @extends Factory<SampleType>
 */
final class SampleTypeFactory extends Factory
{
    protected $model = SampleType::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // S9…, so the codes MasterCode generates in a test (from S0001) never clash.
            'code' => fake()->unique()->numerify('S9###'),
            'name' => fake()->unique()->words(2, true),
            'is_active' => true,
        ];
    }
}

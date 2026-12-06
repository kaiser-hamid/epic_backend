<?php

namespace Modules\Shared\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Billing\Enums\DirectorShareholderKind;
use Modules\Shared\Billing\Models\DirectorShareholder;

/**
 * An active shareholder unless a state says otherwise.
 *
 * @extends Factory<DirectorShareholder>
 */
final class DirectorShareholderFactory extends Factory
{
    protected $model = DirectorShareholder::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => DirectorShareholderKind::Shareholder,
            'code' => fake()->unique()->numerify('DSH####'),
            'name' => fake()->name(),
            'is_active' => true,
        ];
    }

    public function director(): self
    {
        return $this->state(['kind' => DirectorShareholderKind::Director]);
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }
}

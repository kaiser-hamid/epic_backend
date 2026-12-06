<?php

namespace Modules\Shared\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Billing\Enums\SpecialDoctorWardKind;
use Modules\Shared\Billing\Models\SpecialDoctorWard;

/**
 * An active special doctor unless a state says otherwise.
 *
 * @extends Factory<SpecialDoctorWard>
 */
final class SpecialDoctorWardFactory extends Factory
{
    protected $model = SpecialDoctorWard::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => SpecialDoctorWardKind::Doctor,
            'code' => fake()->unique()->numerify('SDW####'),
            'name' => 'Dr. '.fake()->name(),
            'is_active' => true,
        ];
    }

    public function ward(): self
    {
        return $this->state(['kind' => SpecialDoctorWardKind::Ward, 'name' => 'Medical Ward '.fake()->numberBetween(1, 20)]);
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }
}

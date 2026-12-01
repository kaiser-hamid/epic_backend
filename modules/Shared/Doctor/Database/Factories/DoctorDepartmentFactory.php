<?php

namespace Modules\Shared\Doctor\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Doctor\Models\DoctorDepartment;

/**
 * @extends Factory<DoctorDepartment>
 */
final class DoctorDepartmentFactory extends Factory
{
    protected $model = DoctorDepartment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->lexify('DEPT-????'),
            'title' => fake()->unique()->words(2, true),
            'numbering_code' => fake()->unique()->regexify('[A-Z]{2}'),
            'is_active' => true,
        ];
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }
}

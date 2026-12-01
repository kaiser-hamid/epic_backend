<?php

namespace Modules\Shared\Doctor\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Doctor\Models\DoctorDepartment;

/**
 * @extends Factory<Doctor>
 */
final class DoctorFactory extends Factory
{
    protected $model = Doctor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->numerify('DXX#####'),
            'department_id' => DoctorDepartment::factory(),
            'name' => 'Dr. '.fake()->name(),
            'degree' => 'MBBS',
            'address' => fake()->address(),
            'phone' => fake()->regexify('01[3-9][0-9]{8}'),
            'is_active' => true,
            'created_by' => User::factory(),
        ];
    }
}

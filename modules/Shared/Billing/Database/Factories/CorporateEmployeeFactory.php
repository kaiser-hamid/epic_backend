<?php

namespace Modules\Shared\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;
use Modules\Shared\Billing\Models\CorporateEmployee;
use Modules\Shared\Patient\Enums\Gender;

/**
 * An active employee of their group's corporate, aged 35, unless a state says otherwise.
 *
 * @extends Factory<CorporateEmployee>
 */
final class CorporateEmployeeFactory extends Factory
{
    protected $model = CorporateEmployee::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'corporate_checkup_group_id' => CorporateCheckupGroup::factory(),
            'corporate_id' => fn (array $attributes): int => CorporateCheckupGroup::query()->findOrFail($attributes['corporate_checkup_group_id'])->corporate_id,
            'employee_code' => fake()->unique()->bothify('E-####'),
            'name' => fake()->name(),
            'phone' => '017'.fake()->numerify('########'),
            'gender' => Gender::Male,
            'age_years' => 35,
            'date_of_birth' => today()->subYears(35),
            'designation' => fake()->jobTitle(),
            'is_active' => true,
            'created_by' => User::factory(),
        ];
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }
}

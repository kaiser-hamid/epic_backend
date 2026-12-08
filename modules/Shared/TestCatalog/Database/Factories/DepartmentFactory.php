<?php

namespace Modules\Shared\TestCatalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\TestCatalog\Enums\DepartmentKind;
use Modules\Shared\TestCatalog\Enums\TestType;
use Modules\Shared\TestCatalog\Models\Department;

/**
 * A Lab process department unless a state says otherwise.
 *
 * @extends Factory<Department>
 */
final class DepartmentFactory extends Factory
{
    protected $model = Department::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->lexify('DEPT-????'),
            // Q–Z only, so tests can name their own numbering codes (HM, BC…) without a clash.
            'numbering_code' => fake()->unique()->regexify('[Q-Z][A-Z]'),
            'name' => fake()->unique()->words(2, true),
            'test_type' => TestType::Lab,
            'kind' => DepartmentKind::Process,
            'is_active' => true,
        ];
    }

    public function testType(TestType $testType): self
    {
        return $this->state(['test_type' => $testType]);
    }

    public function imaging(): self
    {
        return $this->testType(TestType::Imaging);
    }

    public function bloodBank(): self
    {
        return $this->testType(TestType::BloodBank);
    }

    /**
     * Its items are charges only and open no module record.
     */
    public function charge(): self
    {
        return $this->state(['kind' => DepartmentKind::Charge]);
    }
}

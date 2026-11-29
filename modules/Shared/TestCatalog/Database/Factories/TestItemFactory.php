<?php

namespace Modules\Shared\TestCatalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A Pathology Regular item of a Lab department unless a state says otherwise.
 *
 * @extends Factory<TestItem>
 */
final class TestItemFactory extends Factory
{
    protected $model = TestItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department_id' => DepartmentFactory::new(),
            'code' => fake()->unique()->numerify('ITEM-#####'),
            'name' => fake()->unique()->words(3, true),
            'department_name' => fn (array $attributes): string => Department::findOrFail($attributes['department_id'])->name,
            'discount_group' => DiscountGroup::PathologyRegular,
            'rate' => fake()->numberBetween(100, 5000) * 100,
            'is_active' => true,
        ];
    }

    /**
     * An item of a Blood Bank process department: billing it opens a Blood Bank case.
     */
    public function bloodBank(): self
    {
        return $this->state([
            'department_id' => DepartmentFactory::new()->bloodBank(),
            'discount_group' => DiscountGroup::BloodBank,
        ]);
    }

    /**
     * An item of a Blood Bank charge department: billed with a case, but never opens one.
     */
    public function bloodBankCharge(): self
    {
        return $this->state([
            'department_id' => DepartmentFactory::new()->bloodBank()->charge(),
            'discount_group' => DiscountGroup::BloodBank,
        ]);
    }

    public function discountGroup(?DiscountGroup $discountGroup): self
    {
        return $this->state(['discount_group' => $discountGroup]);
    }

    /**
     * Overrides the bill's discount policy for this item, in percent (0 = never discounted).
     */
    public function discountPercent(int $percent): self
    {
        return $this->state(['discount_rate_bp' => $percent * 100]);
    }
}

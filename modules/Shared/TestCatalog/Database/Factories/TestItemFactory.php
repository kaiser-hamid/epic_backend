<?php

namespace Modules\Shared\TestCatalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A Pathology Regular exam of a Lab department, without delivery hours, unless a state says otherwise.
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
            'kind' => TestItemKind::Exam,
            'department_name' => fn (array $attributes): string => Department::findOrFail($attributes['department_id'])->name,
            'discount_group' => DiscountGroup::PathologyRegular,
            'rate' => fake()->numberBetween(100, 5000) * 100,
            'is_active' => true,
        ];
    }

    /**
     * A service of a Blood Bank process department: billing it opens a Blood Bank case.
     */
    public function bloodBank(): self
    {
        return $this->state([
            'department_id' => DepartmentFactory::new()->bloodBank(),
            'kind' => TestItemKind::Service,
            'discount_group' => DiscountGroup::BloodBank,
        ]);
    }

    /**
     * A service of a Blood Bank charge department: billed with a case, but never opens one.
     */
    public function bloodBankCharge(): self
    {
        return $this->state([
            'department_id' => DepartmentFactory::new()->bloodBank()->charge(),
            'kind' => TestItemKind::Service,
            'discount_group' => DiscountGroup::BloodBank,
        ]);
    }

    /**
     * A charge that is not a test: no delivery time or status, and no share of the bill's rounding while the bill
     * has an exam.
     */
    public function service(): self
    {
        return $this->state(['kind' => TestItemKind::Service]);
    }

    /**
     * The exam's report is ready this many hours after billing, or `$urgentHours` when the line is urgent.
     */
    public function deliveryHours(int $normalHours, ?int $urgentHours = null): self
    {
        return $this->state(['normal_delivery_hours' => $normalHours, 'urgent_delivery_hours' => $urgentHours]);
    }

    /**
     * An urgent delivery charge (D001…) of a Lab charge department, allowing `$minLines` to `$maxLines` urgent
     * lines (null = no upper limit), never discounted.
     */
    public function urgentDelivery(int $minLines, ?int $maxLines): self
    {
        return $this->state([
            'department_id' => DepartmentFactory::new()->charge(),
            'kind' => TestItemKind::UrgentDelivery,
            'discount_group' => null,
            'discount_rate_bp' => 0,
            'urgent_min_lines' => $minLines,
            'urgent_max_lines' => $maxLines,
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

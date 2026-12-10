<?php

namespace Modules\Shared\TestCatalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Enums\NeedleRequirement;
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
     * An urgent delivery charge (DC050…) of a Lab charge department, allowing `$minLines` to `$maxLines` urgent
     * lines (null = no upper limit), never discounted.
     */
    public function urgentDelivery(int $minLines, ?int $maxLines): self
    {
        return $this->state([
            'department_id' => DepartmentFactory::new()->charge(),
            'kind' => TestItemKind::UrgentDelivery,
            'discount_group' => null,
            'discount_rate_bp' => 0,
            'discount_not_allowed' => true,
            'urgent_min_lines' => $minLines,
            'urgent_max_lines' => $maxLines,
        ]);
    }

    /**
     * A needle, tube or container of the Lab charge department, never discounted.
     */
    public function consumable(ConsumableRole $role): self
    {
        return $this->state([
            'department_id' => DepartmentFactory::new()->charge(),
            'kind' => TestItemKind::Consumable,
            'consumable_role' => $role,
            'discount_group' => null,
            'discount_rate_bp' => 0,
            'discount_not_allowed' => true,
        ]);
    }

    /**
     * How the exam's sample is collected: its container (shared on a bill by the same department's exams with the
     * same container, unless `$individually`), its needle and how many times it is drawn.
     */
    public function collection(
        ?TestItem $container,
        NeedleRequirement $needle = NeedleRequirement::Shared,
        bool $individually = false,
        int $count = 1,
    ): self {
        return $this->state([
            'container_item_id' => $container?->id,
            'needle' => $needle,
            'collect_individually' => $individually,
            'collection_count' => $count,
        ]);
    }

    public function discountGroup(?DiscountGroup $discountGroup): self
    {
        return $this->state(['discount_group' => $discountGroup]);
    }

    /**
     * Overrides the bill's discount policy for this item, in percent (0 = Discount Not Allowed).
     */
    public function discountPercent(int $percent): self
    {
        return $this->state(['discount_rate_bp' => $percent * 100, 'discount_not_allowed' => $percent === 0]);
    }

    /**
     * Never discounted on a bill (Discount Not Allowed, own discount 0).
     */
    public function discountNotAllowed(): self
    {
        return $this->discountPercent(0);
    }
}

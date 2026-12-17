<?php

namespace Modules\Shared\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * An active exam group of a checkup corporate, without items unless a state says otherwise.
 *
 * @extends Factory<CorporateCheckupGroup>
 */
final class CorporateCheckupGroupFactory extends Factory
{
    protected $model = CorporateCheckupGroup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'corporate_id' => Corporate::factory()->checkup(),
            'name' => 'Group '.fake()->unique()->bothify('??##'),
            'package_price' => fake()->numberBetween(10, 100) * 10_000,
            'delivery_hours' => 24,
            'is_active' => true,
            'created_by' => User::factory(),
        ];
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }

    /**
     * The group's items in the order given, once each unless a quantity is paired with it.
     *
     * @param  list<TestItem|array{0: TestItem, 1: int}>  $items
     */
    public function withItems(array $items): self
    {
        return $this->afterCreating(function (CorporateCheckupGroup $group) use ($items): void {
            foreach ($items as $index => $item) {
                [$testItem, $quantity] = is_array($item) ? $item : [$item, 1];
                $group->items()->create(['test_item_id' => $testItem->id, 'quantity' => $quantity, 'position' => $index + 1]);
            }
        });
    }
}

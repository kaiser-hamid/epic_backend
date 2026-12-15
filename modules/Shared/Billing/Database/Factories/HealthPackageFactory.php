<?php

namespace Modules\Shared\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Enums\HealthPackageGender;
use Modules\Shared\Billing\Models\HealthPackage;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * An active package without items unless a state says otherwise.
 *
 * @extends Factory<HealthPackage>
 */
final class HealthPackageFactory extends Factory
{
    protected $model = HealthPackage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true).' Package',
            'gender' => HealthPackageGender::Both,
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
     * The package's items in the order given, once each unless a quantity is paired with it.
     *
     * @param  list<TestItem|array{0: TestItem, 1: int}>  $items
     */
    public function withItems(array $items): self
    {
        return $this->afterCreating(function (HealthPackage $package) use ($items): void {
            foreach ($items as $index => $item) {
                [$testItem, $quantity] = is_array($item) ? $item : [$item, 1];
                $package->items()->create(['test_item_id' => $testItem->id, 'quantity' => $quantity, 'position' => $index + 1]);
            }
        });
    }
}

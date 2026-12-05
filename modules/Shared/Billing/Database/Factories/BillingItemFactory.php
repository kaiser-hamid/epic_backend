<?php

namespace Modules\Shared\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\TestCatalog\Database\Factories\TestItemFactory;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Enums\TestType;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Snapshots the item's kind and the test type and kind of its department.
 *
 * @extends Factory<BillingItem>
 */
final class BillingItemFactory extends Factory
{
    protected $model = BillingItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'billing_id' => BillingFactory::new(),
            'test_item_id' => TestItemFactory::new(),
            'quantity' => 1,
            'rate' => 50000,
            'test_type' => fn (array $attributes): TestType => TestItem::query()->with('department')->findOrFail($attributes['test_item_id'])->testType(),
            'item_kind' => fn (array $attributes): TestItemKind => TestItem::query()->findOrFail($attributes['test_item_id'])->kind,
            'opens_record' => fn (array $attributes): bool => TestItem::query()->with('department')->findOrFail($attributes['test_item_id'])->opensRecord(),
            'amount' => 50000,
            'net_amount' => 50000,
        ];
    }
}

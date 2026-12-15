<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Data\HealthPackageTotals;
use Modules\Shared\Billing\Database\Factories\HealthPackageFactory;
use Modules\Shared\Billing\Enums\HealthPackageGender;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A health package (Marketing > Health Packages): a fixed price over a fixed set of exams and the needles and
 * containers they need, offered on the Health Package Entry bill while active. Its rates are the catalog's at any
 * moment (`totals()`), so a rate change moves only its discount.
 */
#[Table('sh_health_packages')]
#[Fillable(['name', 'gender', 'package_price', 'delivery_hours', 'is_active', 'idempotency_key', 'created_by', 'updated_by'])]
#[UseFactory(HealthPackageFactory::class)]
final class HealthPackage extends Model
{
    /** @use HasFactory<HealthPackageFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => HealthPackageGender::class,
            'package_price' => 'integer',
            'delivery_hours' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * The exams first, then the needle and containers, each in the order they were picked.
     *
     * @return HasMany<HealthPackageItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(HealthPackageItem::class)->orderBy('position');
    }

    /**
     * The items as catalog lines, in order. Needs `items.testItem` loaded.
     *
     * @return list<array{item: TestItem, quantity: int}>
     */
    public function lines(): array
    {
        return $this->items
            ->map(fn (HealthPackageItem $item): array => ['item' => $item->testItem, 'quantity' => $item->quantity])
            ->values()
            ->all();
    }

    /**
     * What the package costs at today's rates against its price. Needs `items.testItem` loaded.
     */
    public function totals(): HealthPackageTotals
    {
        return HealthPackageTotals::of($this->lines(), $this->package_price);
    }

    /**
     * Whether every item is still active in the catalog. Needs `items.testItem` loaded.
     */
    public function hasOnlyActiveItems(): bool
    {
        return $this->items->every(fn (HealthPackageItem $item): bool => $item->testItem->is_active && ! $item->testItem->trashed());
    }
}

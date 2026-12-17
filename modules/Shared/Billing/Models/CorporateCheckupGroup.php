<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Data\HealthPackageTotals;
use Modules\Shared\Billing\Database\Factories\CorporateCheckupGroupFactory;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * An exam group of a corporate's pre-health checkup (Marketing > Corporate Checkups), composed like a health package:
 * a fixed price over a fixed set of exams and the needles and containers they need. Its employees are billed it on
 * Corp. Pre-health Entry while it is active. Its rates are the catalog's at any moment (`totals()`).
 */
#[Table('sh_corporate_checkup_groups')]
#[Fillable(['corporate_id', 'name', 'package_price', 'delivery_hours', 'is_active', 'idempotency_key', 'created_by', 'updated_by'])]
#[UseFactory(CorporateCheckupGroupFactory::class)]
final class CorporateCheckupGroup extends Model
{
    /** @use HasFactory<CorporateCheckupGroupFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'package_price' => 'integer',
            'delivery_hours' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Corporate, $this>
     */
    public function corporate(): BelongsTo
    {
        return $this->belongsTo(Corporate::class)->withTrashed();
    }

    /**
     * The exams first, then the needle and containers, each in the order they were picked.
     *
     * @return HasMany<CorporateCheckupGroupItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CorporateCheckupGroupItem::class)->orderBy('position');
    }

    /**
     * @return HasMany<CorporateEmployee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(CorporateEmployee::class);
    }

    /**
     * The items as catalog lines, in order. Needs `items.testItem` loaded.
     *
     * @return list<array{item: TestItem, quantity: int}>
     */
    public function lines(): array
    {
        return $this->items
            ->map(fn (CorporateCheckupGroupItem $item): array => ['item' => $item->testItem, 'quantity' => $item->quantity])
            ->values()
            ->all();
    }

    /**
     * What the group costs at today's rates against its price. Needs `items.testItem` loaded.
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
        return $this->items->every(fn (CorporateCheckupGroupItem $item): bool => $item->testItem->is_active && ! $item->testItem->trashed());
    }
}

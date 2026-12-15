<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * One exam, needle or container of a health package, with its quantity. Its rate is the catalog item's.
 */
#[Table('sh_health_package_items')]
#[Fillable(['health_package_id', 'test_item_id', 'quantity', 'position'])]
final class HealthPackageItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<HealthPackage, $this>
     */
    public function healthPackage(): BelongsTo
    {
        return $this->belongsTo(HealthPackage::class);
    }

    /**
     * @return BelongsTo<TestItem, $this>
     */
    public function testItem(): BelongsTo
    {
        return $this->belongsTo(TestItem::class)->withTrashed();
    }
}

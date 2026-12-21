<?php

namespace Modules\Shared\TestCatalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One service item of an exam (legacy Default Service row): a tube or needle (`item`, a `consumable`) the exam is
 * collected with, and whether it counts (`is_active`).
 */
#[Table('sh_test_item_service_items')]
#[Fillable(['test_item_id', 'service_item_id', 'is_active', 'position'])]
final class TestItemServiceItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * The tube or needle.
     *
     * @return BelongsTo<TestItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(TestItem::class, 'service_item_id')->withTrashed();
    }
}

<?php

namespace Modules\Shared\TestCatalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sample collection of an exam (legacy Extra Exam row): the catalog exam collected (`part`), at which collection
 * sequence (`sequence`, legacy SCN: 1 = the first draw), whether it takes its own tube (`own_tube`, legacy SCI) and
 * whether it counts (`is_active`).
 */
#[Table('sh_test_item_collections')]
#[Fillable(['test_item_id', 'part_item_id', 'sequence', 'own_tube', 'is_active', 'position'])]
final class TestItemCollection extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sequence' => 'integer', 'own_tube' => 'boolean', 'is_active' => 'boolean'];
    }

    /**
     * The panel exam this sample collection belongs to.
     *
     * @return BelongsTo<TestItem, $this>
     */
    public function panel(): BelongsTo
    {
        return $this->belongsTo(TestItem::class, 'test_item_id')->withTrashed();
    }

    /**
     * @return BelongsTo<TestItem, $this>
     */
    public function part(): BelongsTo
    {
        return $this->belongsTo(TestItem::class, 'part_item_id')->withTrashed();
    }
}

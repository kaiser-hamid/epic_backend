<?php

namespace Modules\Shared\TestCatalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sample collection of a panel exam (legacy Extra Exam row): the catalog exam collected (`part`), when
 * (`collection_time_id`, null = the first draw), and whether it takes its own tube (`own_tube`, legacy SCI).
 */
#[Table('sh_test_item_collections')]
#[Fillable(['test_item_id', 'part_item_id', 'collection_time_id', 'own_tube', 'position'])]
final class TestItemCollection extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['own_tube' => 'boolean'];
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

    /**
     * @return BelongsTo<CollectionTime, $this>
     */
    public function collectionTime(): BelongsTo
    {
        return $this->belongsTo(CollectionTime::class, 'collection_time_id');
    }
}

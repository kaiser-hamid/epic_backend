<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * One exam, needle or container of a corporate checkup exam group, with its quantity. Its rate is the catalog item's.
 */
#[Table('sh_corporate_checkup_group_items')]
#[Fillable(['corporate_checkup_group_id', 'test_item_id', 'quantity', 'position'])]
final class CorporateCheckupGroupItem extends Model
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
     * @return BelongsTo<CorporateCheckupGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CorporateCheckupGroup::class, 'corporate_checkup_group_id');
    }

    /**
     * @return BelongsTo<TestItem, $this>
     */
    public function testItem(): BelongsTo
    {
        return $this->belongsTo(TestItem::class)->withTrashed();
    }
}

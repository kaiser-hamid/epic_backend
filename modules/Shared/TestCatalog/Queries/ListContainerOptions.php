<?php

namespace Modules\Shared\TestCatalog\Queries;

use Illuminate\Database\Eloquent\Collection;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * The containers (tubes) an exam can be collected in, for the test item form: active consumables with the
 * `container` role, by name.
 */
final class ListContainerOptions
{
    /**
     * @return Collection<int, TestItem>
     */
    public function get(): Collection
    {
        return TestItem::query()
            ->where('kind', TestItemKind::Consumable)
            ->where('consumable_role', ConsumableRole::Container)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }
}

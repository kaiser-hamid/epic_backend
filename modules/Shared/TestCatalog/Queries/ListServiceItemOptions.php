<?php

namespace Modules\Shared\TestCatalog\Queries;

use Illuminate\Database\Eloquent\Collection;
use Modules\Shared\TestCatalog\Data\ServiceItemOptionsData;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * The tubes and needles an exam can list in its Vacuette & Needle service items: active consumables whose code or
 * name contains the search, an exact code match first, then by name. Capped at 20 rows.
 */
final class ListServiceItemOptions
{
    private const LIMIT = 20;

    /**
     * @return Collection<int, TestItem>
     */
    public function get(ServiceItemOptionsData $data): Collection
    {
        return TestItem::query()
            ->where('kind', TestItemKind::Consumable)
            ->where('is_active', true)
            ->where(fn ($query) => $query
                ->whereLike('code', "%{$data->search}%")
                ->orWhereLike('name', "%{$data->search}%"))
            ->orderByRaw('upper(code) = ? desc', [mb_strtoupper($data->search)])
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get(['id', 'code', 'name', 'consumable_type', 'is_child', 'is_active']);
    }
}

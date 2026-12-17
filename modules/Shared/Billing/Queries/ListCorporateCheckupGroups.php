<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;

/**
 * A company's exam groups (its Exam Groups tab and the employee form's group options), by name, each with its items,
 * today's totals and how many employees have it. `filter[is_active]=true` lists the active ones only.
 */
final class ListCorporateCheckupGroups
{
    /**
     * @return Collection<int, CorporateCheckupGroup>
     */
    public function get(Corporate $corporate, Request $request): Collection
    {
        $active = $request->input('filter.is_active');

        return CorporateCheckupGroup::query()
            ->where('corporate_id', $corporate->id)
            ->when($active !== null, fn ($query) => $query->where('is_active', filter_var($active, FILTER_VALIDATE_BOOLEAN)))
            ->with('items.testItem.department')
            ->withCount('employees')
            ->orderBy('name')
            ->get();
    }
}

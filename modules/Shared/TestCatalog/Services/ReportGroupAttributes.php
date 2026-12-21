<?php

namespace Modules\Shared\TestCatalog\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\TestCatalog\Data\ReportGroupData;
use Modules\Shared\TestCatalog\Models\ReportGroup;

/**
 * Checks a report group form, then fills the report group (new or existing): the name is unique (case ignored).
 */
final class ReportGroupAttributes
{
    /**
     * @throws ValidationException
     */
    public function fill(ReportGroup $reportGroup, ReportGroupData $data): void
    {
        $nameTaken = ReportGroup::query()
            ->whereRaw('lower(name) = ?', [mb_strtolower($data->name)])
            ->when($reportGroup->exists, fn ($query) => $query->whereKeyNot($reportGroup->id))
            ->exists();

        if ($nameTaken) {
            throw ValidationException::withMessages(['name' => 'This name is already taken.']);
        }

        $reportGroup->fill([
            'name' => $data->name,
            'report_header' => $data->reportHeader,
            'sort_order' => $data->sortOrder,
            'is_active' => $data->isActive,
        ]);
    }
}

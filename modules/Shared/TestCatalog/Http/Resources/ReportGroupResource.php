<?php

namespace Modules\Shared\TestCatalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\TestCatalog\Models\ReportGroup;

/**
 * A report group: the page a bill's Group Report exams of the group share, under `report_header`.
 * `test_items_count` (the exams in it) is sent by its list and form only.
 *
 * @mixin ReportGroup
 */
final class ReportGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'report_header' => $this->report_header,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'test_items_count' => $this->whenCounted('testItems'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

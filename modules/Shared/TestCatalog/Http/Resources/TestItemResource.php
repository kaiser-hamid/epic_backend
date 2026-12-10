<?php

namespace Modules\Shared\TestCatalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A billable test. `rate` is integer paisa, shown for reference only; the bill always snapshots it server-side.
 * `test_type` and `opens_record` come from its department (a Blood Bank item with `opens_record` opens a case and
 * needs "Care of"). `discount_group` is the discount table column it is discounted under (null = never by a
 * policy); `discount_percent` overrides the policy for this item (null follows the policy). `discount_not_allowed`:
 * the item is never discounted on a bill (its `discount_percent` is then 0).
 *
 * `kind` is `exam` (has delivery hours and a Normal/Urgent status), `urgent_delivery` (DC050…: allows
 * `urgent_min_lines` to `urgent_max_lines` urgent exam lines, null max = no limit), `service` or `consumable`.
 * `normal_delivery_hours` / `urgent_delivery_hours`: the report is ready this many hours after billing (null = no
 * delivery time; an urgent line without urgent hours uses the normal ones).
 *
 * @mixin TestItem
 */
final class TestItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'short_name' => $this->short_name,
            'kind' => $this->kind->value,
            'normal_delivery_hours' => $this->normal_delivery_hours,
            'urgent_delivery_hours' => $this->urgent_delivery_hours,
            'urgent_min_lines' => $this->urgent_min_lines,
            'urgent_max_lines' => $this->urgent_max_lines,
            'department_id' => $this->department_id,
            'department_name' => $this->department_name,
            'test_type' => $this->testType()->value,
            'opens_record' => $this->opensRecord(),
            'discount_group' => $this->discount_group?->value,
            'rate' => $this->rate,
            'discount_not_allowed' => $this->discount_not_allowed,
            'discount_percent' => $this->discount_rate_bp === null ? null : $this->discount_rate_bp / 100,
        ];
    }
}

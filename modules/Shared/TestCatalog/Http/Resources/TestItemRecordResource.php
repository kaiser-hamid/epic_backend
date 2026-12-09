<?php

namespace Modules\Shared\TestCatalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A test item of Diagnostic System > Configuration > Exams, every field of its form. Money is integer paisa
 * (`rate`, `old_rate`); `discount_rate_bp` is basis points (null = follows the bill's discount policy; 0 exactly when
 * `discount_not_allowed`, the item never discounted). `test_type` and `opens_record` come from the department;
 * `container` is the exam's tube (`{id, code, name}` or null). Needs `department` and `container` loaded.
 *
 * @mixin TestItem
 */
final class TestItemRecordResource extends JsonResource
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
            'department' => DepartmentResource::make($this->department),
            'department_name' => $this->department_name,
            'test_type' => $this->testType()->value,
            'opens_record' => $this->opensRecord(),
            'rate' => $this->rate,
            'old_rate' => $this->old_rate,
            'discount_group' => $this->discount_group?->value,
            'discount_rate_bp' => $this->discount_rate_bp,
            'discount_not_allowed' => $this->discount_not_allowed,
            'normal_delivery_hours' => $this->normal_delivery_hours,
            'urgent_delivery_hours' => $this->urgent_delivery_hours,
            'gender' => $this->gender?->value,
            'urgent_min_lines' => $this->urgent_min_lines,
            'urgent_max_lines' => $this->urgent_max_lines,
            'container' => $this->container === null ? null : ContainerOptionResource::make($this->container),
            'collect_individually' => $this->collect_individually,
            'needle' => $this->needle->value,
            'collection_count' => $this->collection_count,
            'consumable_role' => $this->consumable_role?->value,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

<?php

namespace Modules\Shared\TestCatalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\TestCatalog\Models\Department;

/**
 * A department of the test catalog (Test Type › Department › Test Item). `kind` is `process` (its items open the
 * test type module's record) or `charge`. `numbering_code` (two letters) starts its test item codes. `test_items_count` (the items under it, deleted ones left out) is sent
 * by the department list only.
 *
 * @mixin Department
 */
final class DepartmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'numbering_code' => $this->numbering_code,
            'name' => $this->name,
            'test_type' => $this->test_type->value,
            'kind' => $this->kind->value,
            'is_active' => $this->is_active,
            'test_items_count' => $this->whenCounted('testItems'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

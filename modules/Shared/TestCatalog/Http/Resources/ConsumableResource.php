<?php

namespace Modules\Shared\TestCatalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A consumable of Diagnostic System > Configuration > Consumables: `consumable_type` `tube` or `needle`; `is_child`
 * marks the child (butterfly) needle; `rate` is integer paisa.
 *
 * @mixin TestItem
 */
final class ConsumableResource extends JsonResource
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
            'consumable_type' => $this->consumable_type?->value,
            'is_child' => $this->is_child,
            'rate' => $this->rate,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

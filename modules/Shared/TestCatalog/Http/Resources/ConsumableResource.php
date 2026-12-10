<?php

namespace Modules\Shared\TestCatalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A consumable of Diagnostic System > Configuration > Consumables: a needle, tube or container. `consumable_role` is
 * its type (`container`, `needle`, `child_needle`); `rate` is integer paisa.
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
            'consumable_role' => $this->consumable_role?->value,
            'rate' => $this->rate,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

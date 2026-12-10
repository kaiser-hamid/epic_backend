<?php

namespace Modules\Shared\TestCatalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * An urgent delivery item of Diagnostic System > Configuration > Urgent Delivery. `rate` is integer paisa;
 * `urgent_max_lines` null = no upper limit.
 *
 * @mixin TestItem
 */
final class UrgentDeliveryItemResource extends JsonResource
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
            'rate' => $this->rate,
            'urgent_min_lines' => $this->urgent_min_lines,
            'urgent_max_lines' => $this->urgent_max_lines,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

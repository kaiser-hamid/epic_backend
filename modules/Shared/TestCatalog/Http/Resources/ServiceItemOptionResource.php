<?php

namespace Modules\Shared\TestCatalog\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A tube or needle an exam is (or can be) collected with: `consumable_type` `tube` or `needle`, `is_child` the child
 * (butterfly) needle.
 *
 * @mixin TestItem
 */
final class ServiceItemOptionResource extends JsonResource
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
            'is_active' => $this->is_active,
        ];
    }
}

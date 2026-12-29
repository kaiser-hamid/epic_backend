<?php

namespace Modules\Shared\Printing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Printing\Models\BarcodeLabel;

/**
 * A barcode or label design. `is_in_use`: the application prints it, so its code is fixed and it cannot be deleted.
 *
 * @mixin BarcodeLabel
 */
final class BarcodeLabelResource extends JsonResource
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
            'type' => ['value' => $this->type->value, 'label' => $this->type->label()],
            'ezpx' => $this->ezpx,
            'is_in_use' => $this->isPrintedByApplication(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

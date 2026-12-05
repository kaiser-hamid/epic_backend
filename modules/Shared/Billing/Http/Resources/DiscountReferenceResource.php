<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Data\DiscountReferenceEntry;

/**
 * A record a discount can be given for, as the bill form picks it: `id` (sent as `discount_reference_id`), `code` and
 * `name`.
 *
 * @mixin DiscountReferenceEntry
 */
final class DiscountReferenceResource extends JsonResource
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
        ];
    }
}

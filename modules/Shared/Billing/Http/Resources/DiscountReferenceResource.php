<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Data\DiscountReference;

/**
 * @property DiscountReference $resource
 */
final class DiscountReferenceResource extends JsonResource
{
    /**
     * @return array{code: string, name: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->resource->code,
            'name' => $this->resource->name,
        ];
    }
}

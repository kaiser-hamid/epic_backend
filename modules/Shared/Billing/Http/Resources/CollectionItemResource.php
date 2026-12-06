<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\TestCatalog\Http\Resources\TestItemResource;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A needle or container the bill's tests need: the catalog item (as the test lookup gives it, `kind: consumable`)
 * plus the `quantity` to bill. The needle comes first, then the containers in the order of their tests.
 *
 * @property array{item: TestItem, quantity: int} $resource
 */
final class CollectionItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...TestItemResource::make($this->resource['item'])->toArray($request),
            'quantity' => $this->resource['quantity'],
        ];
    }
}

<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\TestCatalog\Http\Resources\TestItemResource;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * An exam, needle or container of a health package: the catalog item (as the test lookup gives it) plus its
 * `quantity`, `amount` (today's rate × quantity, paisa) and whether it is still active in the catalog (`is_active`;
 * an inactive one keeps the package off bills until it is taken out).
 *
 * @property array{item: TestItem, quantity: int} $resource
 */
final class HealthPackageLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $item = $this->resource['item'];

        return [
            ...TestItemResource::make($item)->toArray($request),
            'quantity' => $this->resource['quantity'],
            'amount' => $item->rate * $this->resource['quantity'],
            'is_active' => $item->is_active && ! $item->trashed(),
        ];
    }
}

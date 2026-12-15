<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Data\HealthPackageTotals;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * The health package form's live totals: its items with today's rates and the totals they make.
 *
 * @property array{lines: list<array{item: TestItem, quantity: int}>, totals: HealthPackageTotals} $resource
 */
final class HealthPackageQuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'items' => HealthPackageLineResource::collection($this->resource['lines']),
            'totals' => HealthPackageTotalsResource::make($this->resource['totals']),
        ];
    }
}

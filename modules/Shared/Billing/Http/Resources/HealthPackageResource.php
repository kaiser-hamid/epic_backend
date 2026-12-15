<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\HealthPackage;

/**
 * A health package (Marketing > Health Packages): who it is for (`gender`), its price and delivery hours, its items in order (exams first, then
 * the needle and containers) with today's rates, and its totals at those rates. `is_billable`: active, every item
 * still active and the price not above the total, so it is offered on a bill.
 *
 * @mixin HealthPackage
 */
final class HealthPackageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $totals = $this->totals();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'gender' => $this->gender,
            'package_price' => $this->package_price,
            'delivery_hours' => $this->delivery_hours,
            'is_active' => $this->is_active,
            'is_billable' => $this->is_active && $this->hasOnlyActiveItems() && ! $totals->isPricedAboveTotal(),
            'items' => HealthPackageLineResource::collection($this->lines()),
            'totals' => HealthPackageTotalsResource::make($totals),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

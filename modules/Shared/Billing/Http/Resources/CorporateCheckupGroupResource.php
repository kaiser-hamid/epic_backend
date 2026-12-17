<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;

/**
 * A company's checkup exam group, shaped like a health package: its price and delivery hours, its items in order
 * (exams first, then the needle and containers) with today's rates, its totals at those rates, and how many employees
 * have it. `is_billable`: active, every item still active and the price not above the total.
 *
 * @mixin CorporateCheckupGroup
 */
final class CorporateCheckupGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $totals = $this->totals();

        return [
            'id' => $this->id,
            'corporate_id' => $this->corporate_id,
            'name' => $this->name,
            'package_price' => $this->package_price,
            'delivery_hours' => $this->delivery_hours,
            'is_active' => $this->is_active,
            'is_billable' => $this->is_active && $this->hasOnlyActiveItems() && ! $totals->isPricedAboveTotal(),
            'employees_count' => $this->whenCounted('employees'),
            'items' => HealthPackageLineResource::collection($this->lines()),
            'totals' => HealthPackageTotalsResource::make($totals),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

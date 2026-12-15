<?php

namespace Modules\Shared\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Billing\Data\HealthPackageTotals;

/**
 * A health package's money at today's rates, paisa: `exam_amount` + `consumable_amount` = `total_amount`; the patient
 * pays `package_price`, the rest is `discount_amount` (null while no price is given). `is_priced_above_total`: the
 * items cost less than the price today, so the package cannot be billed until its price is lowered.
 *
 * @mixin HealthPackageTotals
 */
final class HealthPackageTotalsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'exam_amount' => $this->examAmount,
            'consumable_amount' => $this->consumableAmount,
            'total_amount' => $this->totalAmount,
            'package_price' => $this->packagePrice,
            'discount_amount' => $this->discountAmount,
            'is_priced_above_total' => $this->isPricedAboveTotal(),
        ];
    }
}

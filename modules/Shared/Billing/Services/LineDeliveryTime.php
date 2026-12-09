<?php

namespace Modules\Shared\Billing\Services;

use Carbon\CarbonImmutable;
use Modules\Shared\Billing\Enums\DeliveryStatus;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * When an exam line's report is ready (brief §5, Q10 answered 2026-12-05): its normal delivery hours after billing,
 * or its urgent hours when the line is urgent (the normal ones when the exam has no urgent hours), rounded up to the
 * next quarter hour (21:09 → 21:15; 21:15 exactly stays). Lines that are not exams, and exams without delivery hours,
 * have no delivery time.
 */
final class LineDeliveryTime
{
    private const int ROUND_UP_TO_MINUTES = 15;

    public function for(TestItem $item, ?DeliveryStatus $status, CarbonImmutable $billedAt): ?CarbonImmutable
    {
        if (! $item->kind->isExam() || $item->normal_delivery_hours === null) {
            return null;
        }

        $hours = $status === DeliveryStatus::Urgent
            ? ($item->urgent_delivery_hours ?? $item->normal_delivery_hours)
            : $item->normal_delivery_hours;

        return $billedAt->addHours($hours)->ceilMinutes(self::ROUND_UP_TO_MINUTES);
    }
}

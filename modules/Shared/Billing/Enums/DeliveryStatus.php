<?php

namespace Modules\Shared\Billing\Enums;

/**
 * How fast an exam line's report is wanted. An urgent line uses the exam's urgent delivery hours, and needs an
 * urgent delivery item (DC050, DC100, DC150) on the bill that allows the bill's number of urgent lines. Only exam lines
 * have a delivery status.
 */
enum DeliveryStatus: string
{
    case Normal = 'normal';
    case Urgent = 'urgent';

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::Urgent => 'Urgent',
        };
    }
}

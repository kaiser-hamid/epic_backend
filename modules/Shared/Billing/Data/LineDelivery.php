<?php

namespace Modules\Shared\Billing\Data;

use Carbon\CarbonImmutable;
use Modules\Shared\Billing\Enums\DeliveryStatus;

/**
 * A priced line's delivery: exam lines have a status, and a time when the exam has delivery hours; other lines have
 * neither.
 */
final readonly class LineDelivery
{
    public function __construct(
        public ?DeliveryStatus $status,
        public ?CarbonImmutable $deliveryAt,
    ) {}
}

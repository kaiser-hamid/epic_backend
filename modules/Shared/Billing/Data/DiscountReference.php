<?php

namespace Modules\Shared\Billing\Data;

/**
 * Whom a patient's discount comes through for the patient types that pick one from a list (a corporate client, a
 * director or shareholder, a sister concern, a vendor).
 */
final readonly class DiscountReference
{
    public function __construct(
        public string $code,
        public string $name,
    ) {}
}

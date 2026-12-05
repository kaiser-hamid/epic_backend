<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\DiscountReferenceType;

/**
 * A record a discount can be given for (`DiscountReferenceDirectory`): its `type`, `id` (the morph id on the bill), and
 * the `code` and `name` the bill shows and keeps.
 */
final readonly class DiscountReferenceEntry
{
    public function __construct(
        public DiscountReferenceType $type,
        public int $id,
        public string $code,
        public string $name,
    ) {}
}

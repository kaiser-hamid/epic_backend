<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The bill's discount reference is not an active record of the policy's reference type (`DiscountReferenceDirectory`).
 */
final class DiscountReferenceNotFound extends DomainException
{
    public function __construct(DiscountReferenceType $type)
    {
        parent::__construct(sprintf('No active entry in %s with this %s.', $type->label(), mb_strtolower($type->codeLabel())));
    }

    public function errorCode(): string
    {
        return 'DISCOUNT_REFERENCE_NOT_FOUND';
    }

    public function status(): int
    {
        return 422;
    }
}

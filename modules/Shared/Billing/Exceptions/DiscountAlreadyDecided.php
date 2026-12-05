<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The bill's discount is not waiting for approval: it needs none, or it was already approved or rejected (a
 * decision is final), or the bill was cancelled.
 */
final class DiscountAlreadyDecided extends DomainException
{
    public function __construct()
    {
        parent::__construct('This invoice has no discount waiting for approval.');
    }

    public function errorCode(): string
    {
        return 'DISCOUNT_ALREADY_DECIDED';
    }

    public function status(): int
    {
        return 409;
    }
}

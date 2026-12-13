<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The bill owes the patient nothing: it was not cancelled, nothing was paid on it, or it was refunded already.
 */
final class NothingToRefund extends DomainException
{
    public function __construct()
    {
        parent::__construct('Nothing is to be refunded on this invoice.');
    }

    public function errorCode(): string
    {
        return 'NOTHING_TO_REFUND';
    }

    public function status(): int
    {
        return 409;
    }
}

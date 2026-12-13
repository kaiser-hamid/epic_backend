<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * Exam Cancel would leave the bill without an exam: cancel the whole order instead (Order Cancel).
 */
final class UseOrderCancel extends DomainException
{
    public function __construct()
    {
        parent::__construct('This would cancel every exam on the invoice; cancel the whole order instead.');
    }

    public function errorCode(): string
    {
        return 'USE_ORDER_CANCEL';
    }
}

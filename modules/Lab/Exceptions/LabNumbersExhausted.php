<?php

namespace Modules\Lab\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

final class LabNumbersExhausted extends DomainException
{
    public function __construct()
    {
        parent::__construct('Today\'s LAB Nos have run out (99999 tubes). Bill again tomorrow or call IT.');
    }

    public function errorCode(): string
    {
        return 'LAB_NUMBERS_EXHAUSTED';
    }

    public function status(): int
    {
        return 409;
    }
}

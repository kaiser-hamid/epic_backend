<?php

namespace Modules\Lab\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

final class LabOrderCancelled extends DomainException
{
    public function __construct()
    {
        parent::__construct('The bill\'s lab tests are cancelled.');
    }

    public function errorCode(): string
    {
        return 'LAB_ORDER_CANCELLED';
    }

    public function status(): int
    {
        return 409;
    }
}

<?php

namespace Modules\Lab\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

final class LabTestNotInOrder extends DomainException
{
    public function __construct()
    {
        parent::__construct('An exam is not on this bill.');
    }

    public function errorCode(): string
    {
        return 'LAB_TEST_NOT_IN_ORDER';
    }

    public function status(): int
    {
        return 422;
    }
}

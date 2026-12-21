<?php

namespace Modules\Lab\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

final class LabTestNotInSample extends DomainException
{
    public function __construct()
    {
        parent::__construct('An exam is not in this tube.');
    }

    public function errorCode(): string
    {
        return 'LAB_TEST_NOT_IN_SAMPLE';
    }

    public function status(): int
    {
        return 422;
    }
}

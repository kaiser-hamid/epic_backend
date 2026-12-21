<?php

namespace Modules\Lab\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

final class LabSampleNotInOrder extends DomainException
{
    public function __construct()
    {
        parent::__construct('A tube is not on this bill.');
    }

    public function errorCode(): string
    {
        return 'LAB_SAMPLE_NOT_IN_ORDER';
    }

    public function status(): int
    {
        return 422;
    }
}

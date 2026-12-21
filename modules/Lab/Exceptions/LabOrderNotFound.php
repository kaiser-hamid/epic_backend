<?php

namespace Modules\Lab\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

final class LabOrderNotFound extends DomainException
{
    public function __construct()
    {
        parent::__construct('No lab order of this branch has this invoice or LAB No.');
    }

    public function errorCode(): string
    {
        return 'LAB_ORDER_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}

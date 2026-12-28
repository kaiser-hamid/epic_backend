<?php

namespace Modules\Lab\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

final class LabSampleNotPending extends DomainException
{
    public function __construct(public readonly string $labNo)
    {
        parent::__construct("LAB No {$labNo} is already collected or cancelled.");
    }

    public function errorCode(): string
    {
        return 'LAB_SAMPLE_NOT_PENDING';
    }

    public function status(): int
    {
        return 409;
    }
}

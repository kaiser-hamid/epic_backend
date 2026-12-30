<?php

namespace Modules\Lab\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

final class LabSampleNotCollected extends DomainException
{
    public function __construct(public readonly string $labNo)
    {
        parent::__construct("LAB No {$labNo} is not collected yet. Collect it to print its label.");
    }

    public function errorCode(): string
    {
        return 'LAB_SAMPLE_NOT_COLLECTED';
    }

    public function status(): int
    {
        return 409;
    }
}

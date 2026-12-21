<?php

namespace Modules\Lab\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

final class LabSplitLeavesNoTest extends DomainException
{
    public function __construct()
    {
        parent::__construct('At least one exam must stay in the tube.');
    }

    public function errorCode(): string
    {
        return 'LAB_SPLIT_LEAVES_NO_TEST';
    }

    public function status(): int
    {
        return 422;
    }
}

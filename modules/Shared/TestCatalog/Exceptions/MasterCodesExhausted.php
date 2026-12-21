<?php

namespace Modules\Shared\TestCatalog\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * Every four-digit code of a master's letter (`S0001` to `S9999`) is used.
 */
final class MasterCodesExhausted extends DomainException
{
    public function __construct(string $prefix)
    {
        parent::__construct("No {$prefix} code is left.");
    }

    public function errorCode(): string
    {
        return 'MASTER_CODES_EXHAUSTED';
    }

    public function status(): int
    {
        return 422;
    }
}

<?php

namespace Modules\Shared\TestCatalog\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The department has used every generated three-digit code (up to 999); only a free reserved code is left to pick.
 */
final class ExamCodesExhausted extends DomainException
{
    public function __construct(string $departmentName)
    {
        parent::__construct("{$departmentName} has no free exam code left; pick a reserved code.");
    }

    public function errorCode(): string
    {
        return 'EXAM_CODES_EXHAUSTED';
    }

    public function status(): int
    {
        return 422;
    }
}

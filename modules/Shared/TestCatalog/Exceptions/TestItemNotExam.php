<?php

namespace Modules\Shared\TestCatalog\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * Additional Settings are for exams only, not services, consumables or urgent delivery items.
 */
final class TestItemNotExam extends DomainException
{
    public function __construct()
    {
        parent::__construct('Only exams have Additional Settings.');
    }

    public function errorCode(): string
    {
        return 'TEST_ITEM_NOT_EXAM';
    }

    public function status(): int
    {
        return 422;
    }
}

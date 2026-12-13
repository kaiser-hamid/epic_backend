<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * A bill with a test already taken (a Blood Bank case opened from it) can't be cancelled (Order Cancel).
 */
final class InvoiceTestTaken extends DomainException
{
    public function __construct(public readonly TestType $testType)
    {
        parent::__construct("A {$testType->label()} test on this invoice has already been taken, so it cannot be cancelled.");
    }

    public function errorCode(): string
    {
        return 'INVOICE_TEST_TAKEN';
    }

    public function status(): int
    {
        return 409;
    }
}

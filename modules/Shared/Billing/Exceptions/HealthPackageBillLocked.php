<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A Health Package Entry bill keeps the package's exams and price: Exam Cancel, Post Exam Add and Post Order Discount
 * refuse it. Order Cancel, Due Collection, Refund and the other post-order changes work as usual.
 */
final class HealthPackageBillLocked extends DomainException
{
    public function __construct()
    {
        parent::__construct('This is a health package bill: its exams and price can\'t be changed. Cancel the whole order instead.');
    }

    public function errorCode(): string
    {
        return 'HEALTH_PACKAGE_BILL_LOCKED';
    }

    public function status(): int
    {
        return 409;
    }
}

<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A Corp. Pre-health Entry bill keeps its exam group's exams and price: Exam Cancel, Post Exam Add and Post Order
 * Discount refuse it. Order Cancel works as usual (and frees the employee for another checkup).
 */
final class CorporateCheckupBillLocked extends DomainException
{
    public function __construct()
    {
        parent::__construct('This is a corporate checkup bill: its exams and price can\'t be changed. Cancel the whole order instead.');
    }

    public function errorCode(): string
    {
        return 'CORPORATE_CHECKUP_BILL_LOCKED';
    }

    public function status(): int
    {
        return 409;
    }
}

<?php

namespace Modules\Shared\Billing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A Corp. Pre-health Entry bill's due is the company's to settle, not the patient's: Due Collection refuses it.
 */
final class CorporateCheckupDueLocked extends DomainException
{
    public function __construct()
    {
        parent::__construct('This is a corporate checkup bill: its due is settled by the company, not collected at the counter.');
    }

    public function errorCode(): string
    {
        return 'CORPORATE_CHECKUP_DUE_LOCKED';
    }

    public function status(): int
    {
        return 409;
    }
}

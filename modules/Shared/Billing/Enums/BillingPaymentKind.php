<?php

namespace Modules\Shared\Billing\Enums;

/**
 * Why money was received on a bill (`sh_billing_payments.kind`).
 *
 * - `Initial`: paid when the bill was saved: cash at the counter, or the online payment link's amount as the
 *   gateway reported it.
 * - `DueCollection`: a due taken later at the counter (Due Collection).
 */
enum BillingPaymentKind: string
{
    case Initial = 'initial';
    case DueCollection = 'due_collection';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Initial Collection',
            self::DueCollection => 'Due Collection',
        };
    }
}

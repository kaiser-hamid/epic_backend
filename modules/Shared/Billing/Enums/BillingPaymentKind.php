<?php

namespace Modules\Shared\Billing\Enums;

/**
 * Why money changed hands on a bill (`sh_billing_payments.kind`).
 *
 * - `Initial`: paid when the bill was saved: cash at the counter, or the online payment link's amount as the
 *   gateway reported it.
 * - `DueCollection`: a due taken later at the counter (Due Collection).
 * - `Refund`: money paid back to the patient at the counter (Refund Only), after a cancel. Its amount is positive too;
 *   it lowers the bill's paid amount.
 */
enum BillingPaymentKind: string
{
    case Initial = 'initial';
    case DueCollection = 'due_collection';
    case Refund = 'refund';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Initial Collection',
            self::DueCollection => 'Due Collection',
            self::Refund => 'Refund',
        };
    }
}

<?php

namespace Modules\Shared\Billing\Enums;

/**
 * How a bill was paid when it was saved. Cash is taken at the counter; Other Payment is paid through a provider
 * (bKash, card, ...) named on the payment with its transaction id. Either may leave a due.
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Other => 'Other Payment',
        };
    }
}

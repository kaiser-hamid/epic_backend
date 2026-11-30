<?php

namespace Modules\Shared\Billing\Enums;

/**
 * How a bill is paid. Cash is taken at the counter (and may leave a due); Online is paid by the patient
 * through a payment link texted to them, and prints only once fully paid.
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Online => 'Online Payment',
        };
    }
}

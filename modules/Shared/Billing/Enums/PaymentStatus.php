<?php

namespace Modules\Shared\Billing\Enums;

/**
 * Where a bill's payment stands: `Paid` when nothing is owed, else `Due`.
 */
enum PaymentStatus: string
{
    case Paid = 'paid';
    case Due = 'due';

    /**
     * The status for what is paid against the payable.
     */
    public static function for(int $amount, int $paidAmount): self
    {
        return $paidAmount >= $amount ? self::Paid : self::Due;
    }

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }
}

<?php

namespace Modules\Shared\Billing\Enums;

/**
 * Who took an Other Payment (`sh_billing_payments.provider`), named with the provider's transaction id.
 */
enum PaymentProvider: string
{
    case Bkash = 'bkash';
    case Nagad = 'nagad';
    case Rocket = 'rocket';
    case Upay = 'upay';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';

    public function label(): string
    {
        return match ($this) {
            self::Bkash => 'bKash',
            self::Nagad => 'Nagad',
            self::Rocket => 'Rocket',
            self::Upay => 'Upay',
            self::Card => 'Card',
            self::BankTransfer => 'Bank Transfer',
        };
    }
}

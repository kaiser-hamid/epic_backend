<?php

namespace Modules\Shared\Billing\Enums;

/**
 * Who took an Other Payment (`sh_billing_payments.provider`), named with the provider's transaction id.
 */
enum PaymentProvider: string
{
    case Bkash = 'bkash';
    case Nagad = 'nagad';
    case UcbCard = 'ucb_card';
    case PubaliCard = 'pubali_card';
    case CityCard = 'city_card';
    case PubaliBanglaQr = 'pubali_bangla_qr';

    public function label(): string
    {
        return match ($this) {
            self::Bkash => 'bKash',
            self::Nagad => 'Nagad',
            self::UcbCard => 'UCB (CARD)',
            self::PubaliCard => 'Pubali Bank (CARD)',
            self::CityCard => 'City Bank (CARD)',
            self::PubaliBanglaQr => 'Pubali Bank (Bangla QR)',
        };
    }
}

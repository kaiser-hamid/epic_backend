<?php

namespace Modules\Shared\Billing\Enums;

/**
 * A bill field shown only for some patient types (`PatientType::fields()`, all required). The value is the request
 * key and the `sh_billing` column.
 *
 * - `hn_card_no`: the HN card shown by an HN Card patient (the type is disabled for now).
 */
enum PatientTypeField: string
{
    case HnCardNo = 'hn_card_no';

    public function label(): string
    {
        return match ($this) {
            self::HnCardNo => 'Card Number',
        };
    }
}

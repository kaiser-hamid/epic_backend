<?php

namespace Modules\Shared\Billing\Enums;

/**
 * What a row of `sh_director_shareholders` is: a director or a shareholder.
 */
enum DirectorShareholderKind: string
{
    case Director = 'director';
    case Shareholder = 'shareholder';

    public function label(): string
    {
        return match ($this) {
            self::Director => 'Director',
            self::Shareholder => 'Shareholder',
        };
    }
}

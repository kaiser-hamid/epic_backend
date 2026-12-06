<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Numbering\Contracts\NumberGenerator;

/**
 * Codes of the Config > Marketing lists, e.g. `COR0001`: the list's three-letter prefix
 * (`DiscountReferenceType::codePrefix()`), then the list's own counter padded to four digits. A code already in use
 * (seeded or imported entries, counters cleared by `data:reset`, deleted entries) is skipped, so a new entry never
 * takes an existing code. Call it inside the creating transaction.
 */
final class DiscountReferenceCode
{
    public const SEQUENCE = 'sh.discount_reference';

    public function __construct(private readonly NumberGenerator $numbers) {}

    public function next(DiscountReferenceType $list): string
    {
        do {
            $value = $this->numbers->next(self::SEQUENCE, $list->value);
            $code = $list->codePrefix().str_pad((string) $value, 4, '0', STR_PAD_LEFT);
        } while ($list->listModelClass()::query()->withTrashed()->where('code', $code)->exists());

        return $code;
    }
}

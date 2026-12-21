<?php

namespace Modules\Shared\TestCatalog\Enums;

/**
 * What a consumable is (legacy service items CNT03, NDL01): a tube (vacuette, vial, sterile container; an exam is
 * collected in one) or a needle. A needle may be the child (butterfly) needle (`is_child`), used for patients under
 * 1 year. Not the legacy exam "Container", which is material for a lab machine.
 */
enum ConsumableType: string
{
    case Tube = 'tube';
    case Needle = 'needle';

    public function label(): string
    {
        return match ($this) {
            self::Tube => 'Tube',
            self::Needle => 'Needle',
        };
    }

    /**
     * The start of the codes of this type's consumables (then three digits), never a department's two-letter
     * numbering code: `CNT` for tubes, `NDL` for needles.
     */
    public function codePrefix(): string
    {
        return match ($this) {
            self::Tube => 'CNT',
            self::Needle => 'NDL',
        };
    }
}

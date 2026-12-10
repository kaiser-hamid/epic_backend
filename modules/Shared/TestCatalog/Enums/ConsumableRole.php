<?php

namespace Modules\Shared\TestCatalog\Enums;

/**
 * What a `consumable` catalog item is used for when a bill adds it.
 *
 * - `container`: a tube or container (EDTA, Clot Activator…), chosen per exam.
 * - `needle`: the needle used for patients 1 year and older.
 * - `child_needle`: the butterfly needle used for infants under 1 year.
 *
 * At most one item is active per needle role. Each role has its code prefix (`codePrefix()`): a new consumable is
 * coded like an exam, with the prefix in place of a department's numbering code (`CNT011`, `NDL011`).
 */
enum ConsumableRole: string
{
    case Container = 'container';
    case Needle = 'needle';
    case ChildNeedle = 'child_needle';

    public function label(): string
    {
        return match ($this) {
            self::Container => 'Container',
            self::Needle => 'Needle',
            self::ChildNeedle => 'Child Needle (Butterfly)',
        };
    }

    /**
     * The start of the codes of this role's consumables. Three letters, so it never matches a department's two-letter
     * numbering code. Needles and butterfly needles share theirs.
     */
    public function codePrefix(): string
    {
        return match ($this) {
            self::Container => 'CNT',
            self::Needle, self::ChildNeedle => 'NDL',
        };
    }
}

<?php

namespace Modules\Shared\TestCatalog\Enums;

use Modules\Shared\TestCatalog\Services\MasterCode;

/**
 * What a `consumable` catalog item is used for when a bill adds it.
 *
 * - `container`: a tube or container (EDTA, Clot Activator…), chosen per exam.
 * - `needle`: the needle used for patients 1 year and older.
 * - `child_needle`: the butterfly needle used for infants under 1 year.
 *
 * At most one item is active per needle role. Each role has its code prefix (`codePrefix()`): a new needle is coded
 * like an exam, with the prefix in place of a department's numbering code (`NDL011`); a container takes `C` + four
 * digits (`C0001`, `MasterCode`), like the legacy container master.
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
     * The start of the codes of this role's consumables, never a department's two-letter numbering code: `C` (then
     * four digits) for containers, `NDL` (then three) for needles and butterfly needles.
     */
    public function codePrefix(): string
    {
        return match ($this) {
            self::Container => MasterCode::CONTAINER,
            self::Needle, self::ChildNeedle => 'NDL',
        };
    }

    /**
     * Whether its codes are four-digit master codes (`MasterCode`), generated only: no reserved code can be picked.
     */
    public function hasMasterCode(): bool
    {
        return $this === self::Container;
    }
}

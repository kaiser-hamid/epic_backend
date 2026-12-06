<?php

namespace Modules\Shared\TestCatalog\Enums;

/**
 * What a `consumable` catalog item is used for when a bill adds it.
 *
 * - `container`: a tube or container (EDTA, Clot Activator…), chosen per exam.
 * - `needle`: the needle used for patients 1 year and older.
 * - `child_needle`: the butterfly needle used for infants under 1 year.
 *
 * At most one item is active per needle role.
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
}

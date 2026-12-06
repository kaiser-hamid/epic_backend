<?php

namespace Modules\Shared\TestCatalog\Enums;

/**
 * Whether an exam's sample is drawn with a needle, and whether it shares the bill's needle (lab visit, 2026-12-06).
 *
 * - `none`: no needle (urine, stool, swabs, imaging).
 * - `shared`: ordinary pathology. Every shared exam on a bill uses the one needle.
 * - `separate`: a special test that takes its own needle.
 *
 * An exam drawn more than once (`collection_count`, e.g. 2 hours later) takes a needle for each extra draw.
 */
enum NeedleRequirement: string
{
    case None = 'none';
    case Shared = 'shared';
    case Separate = 'separate';

    public function label(): string
    {
        return match ($this) {
            self::None => 'No needle',
            self::Shared => 'Shared needle',
            self::Separate => 'Separate needle',
        };
    }
}

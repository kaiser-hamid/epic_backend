<?php

namespace Modules\Shared\TestCatalog\Enums;

/**
 * Whether an exam's sample is drawn with a needle, and whether it shares the bill's needle (lab visit, 2026-12-06).
 *
 * - `none`: no needle (urine, stool, swabs, imaging).
 * - `shared`: ordinary pathology. Every shared exam a bill draws at one collection time uses the one needle, so a bill
 *   takes a needle for each collection time it draws blood at (the first draw, 2 hours later…).
 * - `separate`: a special test that takes its own needle (legacy Collect Needle Individually).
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

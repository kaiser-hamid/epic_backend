<?php

namespace Modules\Shared\TestCatalog\Enums;

/**
 * Which report page an exam prints on (legacy Exam Setup › Report Group). Pages are made per bill by Lab.
 *
 * - `single`: its own page (Single Report).
 * - `group`: the page it shares with the bill's other exams of its report group (Group Report).
 * - `none`: no report page (Null), e.g. a sample collected only to be sent out.
 */
enum ReportType: string
{
    case Single = 'single';
    case Group = 'group';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Single Report',
            self::Group => 'Group Report',
            self::None => 'No Report',
        };
    }
}

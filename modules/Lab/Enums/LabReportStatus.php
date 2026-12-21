<?php

namespace Modules\Lab\Enums;

/**
 * A report page: open while any of its tests is active.
 */
enum LabReportStatus: string
{
    case Open = 'open';
    case Cancelled = 'cancelled';
}

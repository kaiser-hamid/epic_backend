<?php

namespace Modules\Lab\Enums;

/**
 * A bill's lab order: open while any of its tests is, cancelled once none is (Exam Cancel of every exam, Order Cancel).
 */
enum LabOrderStatus: string
{
    case Open = 'open';
    case Cancelled = 'cancelled';
}

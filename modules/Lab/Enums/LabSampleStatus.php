<?php

namespace Modules\Lab\Enums;

/**
 * A tube (one LAB No): pending until the phlebotomist collects it; cancelled once none of its tests is active.
 */
enum LabSampleStatus: string
{
    case Pending = 'pending';
    case Collected = 'collected';
    case Cancelled = 'cancelled';
}

<?php

namespace Modules\Lab\Enums;

/**
 * A tube (one LAB No): not collected until the phlebotomist collects it; cancelled once none of its tests is active.
 */
enum LabSampleStatus: string
{
    case NotCollected = 'not_collected';
    case Collected = 'collected';
    case Cancelled = 'cancelled';
}

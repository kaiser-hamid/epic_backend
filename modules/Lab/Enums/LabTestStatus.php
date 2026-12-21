<?php

namespace Modules\Lab\Enums;

/**
 * A billed exam, or one sample collection of a panel, in its tube: cancelled with its bill line.
 */
enum LabTestStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
}

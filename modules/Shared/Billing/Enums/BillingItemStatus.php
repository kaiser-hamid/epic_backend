<?php

namespace Modules\Shared\Billing\Enums;

/**
 * A bill line's status: `Cancelled` once Post Order Exam Cancel took it off the bill (kept, never deleted). The
 * bill's totals, copies and the test types it is asked about cover its active lines only.
 */
enum BillingItemStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
}

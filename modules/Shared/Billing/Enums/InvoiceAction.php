<?php

namespace Modules\Shared\Billing\Enums;

/**
 * The buttons the bill form shows for a saved bill (`allowed_actions`). The backend decides them from the
 * bill's state (and, for the discount, the user's approval permission), so the form only renders them.
 */
enum InvoiceAction: string
{
    case Print = 'print';
    /** Cancel a bill nothing was paid on (a reason is required). */
    case Cancel = 'cancel';
    /** Approve the pending discount, as requested or changed (cash in-charge). */
    case ApproveDiscount = 'approve_discount';
    /** Reject the pending discount, with a remark (cash in-charge). */
    case RejectDiscount = 'reject_discount';
}

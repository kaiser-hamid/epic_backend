<?php

namespace Modules\Shared\Billing\Enums;

/**
 * The buttons the bill form shows for a saved bill (`allowed_actions`). The backend decides them from the
 * bill's payment status (and, for the discount, the user's approval permission), so the form only renders them.
 */
enum InvoiceAction: string
{
    case Print = 'print';
    /** Ask the gateway whether the online payment has arrived. */
    case Refresh = 'refresh';
    /** Text the patient a fresh payment link. */
    case ResendLink = 'resend_link';
    /** Cancel a bill nothing was paid on (a reason is required). */
    case Cancel = 'cancel';
    /** Approve the pending discount, as requested or changed (cash in-charge). */
    case ApproveDiscount = 'approve_discount';
    /** Reject the pending discount, with a remark (cash in-charge). */
    case RejectDiscount = 'reject_discount';
}

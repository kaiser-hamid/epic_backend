<?php

namespace Modules\Shared\Billing\Enums;

/**
 * The buttons the bill form shows for a saved bill (`allowed_actions`). The backend decides them from the
 * bill's payment status, so the form only renders them.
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
}

<?php

namespace Modules\Shared\Billing\Enums;

/**
 * What billing texts patients for, as recorded in the SMS log (`sh_sms_logs.purpose`).
 */
enum BillingSmsPurpose: string
{
    /** The bill was saved: its number, the patient, the amount and the delivery time. */
    case InvoiceConfirmation = 'sh.billing.invoice_confirmation';
}

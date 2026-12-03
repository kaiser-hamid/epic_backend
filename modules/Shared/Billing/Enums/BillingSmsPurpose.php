<?php

namespace Modules\Shared\Billing\Enums;

/**
 * What billing texts patients for, as recorded in the SMS log (`sh_sms_logs.purpose`).
 */
enum BillingSmsPurpose: string
{
    case PaymentLink = 'sh.billing.payment_link';
}

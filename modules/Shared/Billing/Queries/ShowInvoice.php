<?php

namespace Modules\Shared\Billing\Queries;

use Modules\Shared\Billing\Models\Billing;

final class ShowInvoice
{
    public function get(Billing $billing): Billing
    {
        return $billing->load([
            'patient',
            'discount',
            'discountEmployee',
            'discountDoctor',
            'items.testItem',
            'referral.doctor',
            'referral.secondDoctor',
            'referral.referredByStaff',
            'creator',
            'canceller',
        ]);
    }
}

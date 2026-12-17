<?php

namespace Modules\Shared\Billing\Queries;

use Modules\Shared\Billing\Data\PricedExtraDiscount;
use Modules\Shared\Billing\Data\QuoteInvoiceDiscountData;
use Modules\Shared\Billing\Exceptions\CorporateCheckupBillLocked;
use Modules\Shared\Billing\Exceptions\DiscountExceedsDue;
use Modules\Shared\Billing\Exceptions\HealthPackageBillLocked;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Services\InvoiceExtraDiscountPricer;

/**
 * What a Post Order Discount would make of the bill (the extra discount, its limits and the bill's totals after it);
 * nothing is saved.
 */
final class QuoteInvoiceDiscount
{
    public function __construct(private readonly InvoiceExtraDiscountPricer $pricer) {}

    /**
     * @throws DiscountExceedsDue
     * @throws HealthPackageBillLocked
     * @throws CorporateCheckupBillLocked
     */
    public function get(Billing $billing, QuoteInvoiceDiscountData $data): PricedExtraDiscount
    {
        $billing->ensureLinesUnlocked();

        $billing->load(['items' => fn ($query) => $query->orderBy('id')]);

        return $this->pricer->price($billing, $data->amount, $data->rateBp);
    }
}

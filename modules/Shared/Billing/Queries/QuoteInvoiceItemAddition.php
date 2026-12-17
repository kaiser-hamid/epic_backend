<?php

namespace Modules\Shared\Billing\Queries;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Data\AddedItemsData;
use Modules\Shared\Billing\Data\PricedItemAddition;
use Modules\Shared\Billing\Exceptions\CorporateCheckupBillLocked;
use Modules\Shared\Billing\Exceptions\HealthPackageBillLocked;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Services\InvoiceItemAdditionPricer;

/**
 * What an Exam Add would bill for these exams, and the bill's totals after it; nothing is saved.
 */
final class QuoteInvoiceItemAddition
{
    public function __construct(private readonly InvoiceItemAdditionPricer $pricer) {}

    /**
     * @throws ValidationException
     * @throws HealthPackageBillLocked
     * @throws CorporateCheckupBillLocked
     */
    public function get(Billing $billing, AddedItemsData $data): PricedItemAddition
    {
        $billing->ensureLinesUnlocked();

        $billing->load(['discount', 'items' => fn ($query) => $query->orderBy('id'), 'items.testItem' => fn ($query) => $query->withTrashed()]);

        return $this->pricer->price($billing, $data->items);
    }
}

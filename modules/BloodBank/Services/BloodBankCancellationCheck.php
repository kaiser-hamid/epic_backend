<?php

namespace Modules\BloodBank\Services;

use Modules\BloodBank\Models\PatientCase;
use Modules\Shared\Billing\Contracts\InvoiceCancellationCheck;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Order Cancel and Exam Cancel ask Blood Bank which of a bill's lines were taken: every Blood Bank line once a Blood
 * Bank case was opened from the bill.
 */
final class BloodBankCancellationCheck implements InvoiceCancellationCheck
{
    public function testTypes(): array
    {
        return [TestType::BloodBank];
    }

    public function takenItemIds(int $billingId): array
    {
        if (! PatientCase::query()->where('billing_id', $billingId)->exists()) {
            return [];
        }

        return BillingItem::query()
            ->where('billing_id', $billingId)
            ->where('test_type', TestType::BloodBank)
            ->orderBy('id')
            ->pluck('id')
            ->all();
    }
}

<?php

namespace Modules\BloodBank\Services;

use Modules\BloodBank\Models\PatientCase;
use Modules\Shared\Billing\Contracts\InvoiceCancellationCheck;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * Order Cancel asks Blood Bank whether a bill may still be cancelled: not once a Blood Bank case was opened from it.
 */
final class BloodBankCancellationCheck implements InvoiceCancellationCheck
{
    public function testType(): TestType
    {
        return TestType::BloodBank;
    }

    public function allowsCancel(int $billingId): bool
    {
        return ! PatientCase::query()->where('billing_id', $billingId)->exists();
    }
}

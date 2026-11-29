<?php

namespace Modules\Shared\Billing\Services;

use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\InvoiceItemData;
use Modules\Shared\Billing\Data\PricedInvoice;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Exceptions\DiscountPolicyNotAllowed;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Prices a bill from the catalog, for both the live preview and the saved bill, so they always agree: snapshots
 * each item's rate, discount group, discount override, test type and department kind, checks the policy is an
 * active one of the patient type, then runs the calculator. Items may be of any test type. Items are expected to
 * exist and be active (validated on the request).
 */
final class InvoicePricer
{
    public function __construct(private readonly InvoiceCalculator $calculator) {}

    /**
     * @param  list<InvoiceItemData>  $items
     *
     * @throws DiscountPolicyNotAllowed
     */
    public function price(array $items, PatientType $patientType, ?int $discountPolicyId): PricedInvoice
    {
        $catalog = TestItem::query()->with('department')->findMany(array_column($items, 'testItemId'))->keyBy('id');

        $discountPolicy = $discountPolicyId === null ? null : $this->discountPolicy($patientType, $discountPolicyId);

        $testItems = [];
        $lines = [];

        foreach ($items as $item) {
            $testItem = $catalog[$item->testItemId];
            $testItems[$item->testItemId] = $testItem;
            $lines[] = new BillLineInput(
                testItemId: $item->testItemId,
                quantity: $item->quantity,
                rate: $testItem->rate,
                discountGroup: $testItem->discount_group,
                itemDiscountRateBp: $testItem->discount_rate_bp,
            );
        }

        return new PricedInvoice(
            testItems: $testItems,
            patientType: $patientType,
            discountPolicy: $discountPolicy,
            totals: $this->calculator->calculate($lines, $discountPolicy?->rates()),
        );
    }

    /**
     * @throws DiscountPolicyNotAllowed
     */
    private function discountPolicy(PatientType $patientType, int $discountPolicyId): DiscountPolicy
    {
        return DiscountPolicy::query()
            ->where('patient_type', $patientType)
            ->where('is_active', true)
            ->find($discountPolicyId)
            ?? throw new DiscountPolicyNotAllowed;
    }
}

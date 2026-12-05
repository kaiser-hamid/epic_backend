<?php

namespace Modules\Shared\Billing\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Data\BillLineInput;
use Modules\Shared\Billing\Data\InvoiceItemData;
use Modules\Shared\Billing\Data\LineDelivery;
use Modules\Shared\Billing\Data\PricedInvoice;
use Modules\Shared\Billing\Enums\DeliveryStatus;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Exceptions\DiscountPolicyNotAllowed;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Prices a bill from the catalog, for both the live preview and the saved bill, so they always agree: snapshots
 * each item's rate, kind, discount group, discount override, test type and department kind, checks the policy is an
 * active one of the patient type, then runs the calculator. Items may be of any test type. Items are expected to
 * exist and be active (validated on the request).
 *
 * It also times each exam line (normal or urgent hours after `billedAt`), proposes the bill's delivery time (the
 * earliest exam line's) unless the user picked one, and checks the urgent lines against the urgent delivery item.
 * Only exam lines may be urgent, and an urgent delivery item is billed once.
 */
final class InvoicePricer
{
    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly LineDeliveryTime $lineDeliveryTime,
        private readonly UrgentDeliveryRule $urgentDeliveryRule,
    ) {}

    /**
     * @param  list<InvoiceItemData>  $items
     * @param  CarbonImmutable|null  $deliveryAt  the bill's delivery time the user picked, if any
     *
     * @throws DiscountPolicyNotAllowed
     * @throws ValidationException
     */
    public function price(array $items, PatientType $patientType, ?int $discountPolicyId, ?CarbonImmutable $deliveryAt = null): PricedInvoice
    {
        $catalog = TestItem::query()->with('department')->findMany(array_column($items, 'testItemId'))->keyBy('id');

        $discountPolicy = $discountPolicyId === null ? null : $this->discountPolicy($patientType, $discountPolicyId);
        $billedAt = now()->toImmutable();

        $testItems = [];
        $lines = [];
        $deliveries = [];
        $urgentLines = [];

        foreach ($items as $index => $item) {
            $testItem = $catalog[$item->testItemId];
            $this->ensureBillable($index, $item, $testItem);

            $status = $testItem->kind->isExam() ? $item->deliveryStatus : null;
            $testItems[$item->testItemId] = $testItem;
            $deliveries[$item->testItemId] = new LineDelivery($status, $this->lineDeliveryTime->for($testItem, $status, $billedAt));
            $urgentLines[] = ['item' => $testItem, 'status' => $status];
            $lines[] = new BillLineInput(
                testItemId: $item->testItemId,
                quantity: $item->quantity,
                rate: $testItem->rate,
                kind: $testItem->kind,
                discountGroup: $testItem->discount_group,
                itemDiscountRateBp: $testItem->discount_rate_bp,
            );
        }

        $defaultDeliveryAt = $this->earliest($deliveries);

        return new PricedInvoice(
            testItems: $testItems,
            patientType: $patientType,
            discountPolicy: $discountPolicy,
            totals: $this->calculator->calculate($lines, $discountPolicy?->rates()),
            deliveries: $deliveries,
            billedAt: $billedAt,
            defaultDeliveryAt: $defaultDeliveryAt,
            deliveryAt: $deliveryAt ?? $defaultDeliveryAt,
            urgentDeliveryMismatch: $this->urgentDeliveryRule->mismatch($urgentLines),
        );
    }

    /**
     * Only exam lines may be urgent; an urgent delivery item is billed once.
     *
     * @throws ValidationException
     */
    private function ensureBillable(int $index, InvoiceItemData $item, TestItem $testItem): void
    {
        if ($item->deliveryStatus === DeliveryStatus::Urgent && ! $testItem->kind->isExam()) {
            throw ValidationException::withMessages([
                "items.{$index}.delivery_status" => "{$testItem->name} is not a test, so it can't be urgent.",
            ]);
        }

        if ($testItem->kind === TestItemKind::UrgentDelivery && $item->quantity > 1) {
            throw ValidationException::withMessages([
                "items.{$index}.quantity" => "{$testItem->name} is billed once.",
            ]);
        }
    }

    /**
     * @param  array<int, LineDelivery>  $deliveries
     */
    private function earliest(array $deliveries): ?CarbonImmutable
    {
        $earliest = null;

        foreach ($deliveries as $delivery) {
            if ($delivery->deliveryAt !== null && ($earliest === null || $delivery->deliveryAt->lessThan($earliest))) {
                $earliest = $delivery->deliveryAt;
            }
        }

        return $earliest;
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

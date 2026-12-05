<?php

namespace Modules\Shared\Billing\Data;

use Carbon\CarbonImmutable;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\TestCatalog\Enums\TestType;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A bill priced but not saved: the catalog item of each line (with its department), the patient type and discount
 * policy it uses, the computed totals, each line's delivery, and the bill's delivery time. A bill may mix test types.
 *
 * `deliveryAt` is the time the user picked, else `defaultDeliveryAt` (the earliest exam line's), else null when no
 * line has a delivery time. `urgentDeliveryMismatch` says why the urgent lines don't match the urgent delivery item:
 * a warning on the quote, a refusal on save. `customDiscount` is the custom discount typed for a custom policy, resolved
 * to an amount and a rate (null when none was typed).
 */
final readonly class PricedInvoice
{
    /**
     * @param  array<int, TestItem>  $testItems  test item id => item with `department` loaded, in bill order
     * @param  array<int, LineDelivery>  $deliveries  test item id => its line's delivery
     */
    public function __construct(
        public array $testItems,
        public PatientType $patientType,
        public ?DiscountPolicy $discountPolicy,
        public InvoiceTotals $totals,
        public array $deliveries,
        public CarbonImmutable $billedAt,
        public ?CarbonImmutable $defaultDeliveryAt,
        public ?CarbonImmutable $deliveryAt,
        public ?string $urgentDeliveryMismatch,
        public ?CustomDiscount $customDiscount = null,
    ) {}

    public function testTypeOf(int $testItemId): TestType
    {
        return $this->testItems[$testItemId]->testType();
    }

    public function opensRecord(int $testItemId): bool
    {
        return $this->testItems[$testItemId]->opensRecord();
    }

    public function deliveryOf(int $testItemId): LineDelivery
    {
        return $this->deliveries[$testItemId];
    }

    /**
     * Whether the line is ready after the bill's delivery time, so it shows its own.
     */
    public function deliversAfterBill(int $testItemId): bool
    {
        $lineDeliveryAt = $this->deliveries[$testItemId]->deliveryAt;

        return $lineDeliveryAt !== null && $this->deliveryAt !== null && $lineDeliveryAt->greaterThan($this->deliveryAt);
    }

    /**
     * The distinct test types on the bill, in the order they first appear.
     *
     * @return list<TestType>
     */
    public function testTypes(): array
    {
        return $this->distinct(array_map(fn (TestItem $item): TestType => $item->testType(), $this->testItems));
    }

    /**
     * The test types with at least one `process` line: the modules that open their record from this bill.
     *
     * @return list<TestType>
     */
    public function recordTestTypes(): array
    {
        return $this->distinct(array_map(
            fn (TestItem $item): TestType => $item->testType(),
            array_filter($this->testItems, fn (TestItem $item): bool => $item->opensRecord()),
        ));
    }

    /**
     * @param  array<int, TestType>  $testTypes
     * @return list<TestType>
     */
    private function distinct(array $testTypes): array
    {
        $distinct = [];

        foreach ($testTypes as $testType) {
            $distinct[$testType->value] = $testType;
        }

        return array_values($distinct);
    }
}

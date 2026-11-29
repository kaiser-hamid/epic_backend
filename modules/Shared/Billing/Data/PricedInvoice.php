<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\TestCatalog\Enums\TestType;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A bill priced but not saved: the catalog item of each line (with its department), the patient type and discount
 * policy it uses, and the computed totals. A bill may mix test types.
 */
final readonly class PricedInvoice
{
    /**
     * @param  array<int, TestItem>  $testItems  test item id => item with `department` loaded, in bill order
     */
    public function __construct(
        public array $testItems,
        public PatientType $patientType,
        public ?DiscountPolicy $discountPolicy,
        public InvoiceTotals $totals,
    ) {}

    public function testTypeOf(int $testItemId): TestType
    {
        return $this->testItems[$testItemId]->testType();
    }

    public function opensRecord(int $testItemId): bool
    {
        return $this->testItems[$testItemId]->opensRecord();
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

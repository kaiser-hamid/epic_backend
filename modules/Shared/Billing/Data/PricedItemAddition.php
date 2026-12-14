<?php

namespace Modules\Shared\Billing\Data;

use Carbon\CarbonImmutable;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Exams to add to an issued bill, priced by `InvoiceItemAdditionPricer`. `addedTotals` covers the new lines only;
 * the bill's active lines are kept as they are, so the bill after the add is their sums plus `addedTotals`.
 * `discountName` is the policy the new lines were discounted at: the bill's own, or General Patient.
 */
final readonly class PricedItemAddition
{
    /**
     * @param  list<BillingItem>  $existing  the bill's active lines, in bill order
     * @param  list<BillLineInput>  $newLines
     * @param  array<int, TestItem>  $testItems  test item id => new item with `department` loaded
     * @param  array<int, LineDelivery>  $deliveries  test item id => the new line's delivery
     */
    public function __construct(
        public Billing $billing,
        public array $existing,
        public array $newLines,
        public array $testItems,
        public array $deliveries,
        public InvoiceTotals $addedTotals,
        public int $requestedDiscountAmount,
        public bool $requiresApproval,
        public ?string $discountName,
        public ?string $urgentDeliveryMismatch,
        public CarbonImmutable $billedAt,
    ) {}

    /**
     * The new lines as priced, in the order sent.
     *
     * @return list<PricedLine>
     */
    public function addedLines(): array
    {
        return $this->addedTotals->lines;
    }

    /**
     * @return array{subtotal_amount: int, discount_amount: int, amount: int}
     */
    public function addedAmounts(): array
    {
        return [
            'subtotal_amount' => $this->addedTotals->subtotalAmount,
            'discount_amount' => $this->addedTotals->discountAmount,
            'amount' => $this->addedTotals->amount,
        ];
    }

    /**
     * The whole bill after the add.
     */
    public function billAmounts(): BillAmounts
    {
        return BillAmounts::of($this->existing)->plus($this->addedTotals);
    }
}

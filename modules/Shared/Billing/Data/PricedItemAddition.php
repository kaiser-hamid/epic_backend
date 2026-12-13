<?php

namespace Modules\Shared\Billing\Data;

use Carbon\CarbonImmutable;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Exams to add to an issued bill, priced at the bill's discount (`InvoiceItemAdditionPricer`). `totals` covers the
 * whole bill after the add: the active lines first, in bill order, then the new lines.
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
        public InvoiceTotals $totals,
        public int $requestedDiscountAmount,
        public bool $requiresApproval,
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
        return array_slice($this->totals->lines, count($this->existing));
    }

    /**
     * The existing lines repriced (their rounding share may move).
     *
     * @return list<PricedLine>
     */
    public function existingLines(): array
    {
        return array_slice($this->totals->lines, 0, count($this->existing));
    }

    /**
     * @return array{subtotal_amount: int, discount_amount: int, amount: int}
     */
    public function addedAmounts(): array
    {
        $lines = $this->addedLines();

        return [
            'subtotal_amount' => array_sum(array_map(fn (PricedLine $line): int => $line->amount, $lines)),
            'discount_amount' => array_sum(array_map(fn (PricedLine $line): int => $line->discountAmount, $lines)),
            'amount' => array_sum(array_map(fn (PricedLine $line): int => $line->netAmount, $lines)),
        ];
    }
}

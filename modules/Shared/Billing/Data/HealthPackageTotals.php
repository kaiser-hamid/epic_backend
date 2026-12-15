<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A health package's money in paisa at today's catalog rates: its exams (`examAmount`) and its needles and
 * containers (`consumableAmount`) make `totalAmount`; the patient pays `packagePrice`, so the discount is the rest.
 * Only the price is fixed: a rate change moves the totals and the discount. A price above the total (rates lowered
 * since the package was saved) leaves no discount and makes the package unbillable until its price is changed.
 */
final readonly class HealthPackageTotals
{
    public function __construct(
        public int $examAmount,
        public int $consumableAmount,
        public int $totalAmount,
        public ?int $packagePrice,
        public ?int $discountAmount,
    ) {}

    /**
     * @param  list<array{item: TestItem, quantity: int}>  $lines
     */
    public static function of(array $lines, ?int $packagePrice): self
    {
        $examAmount = 0;
        $consumableAmount = 0;

        foreach ($lines as ['item' => $item, 'quantity' => $quantity]) {
            if ($item->kind === TestItemKind::Consumable) {
                $consumableAmount += $item->rate * $quantity;
            } else {
                $examAmount += $item->rate * $quantity;
            }
        }

        $totalAmount = $examAmount + $consumableAmount;

        return new self(
            examAmount: $examAmount,
            consumableAmount: $consumableAmount,
            totalAmount: $totalAmount,
            packagePrice: $packagePrice,
            discountAmount: $packagePrice === null ? null : max($totalAmount - $packagePrice, 0),
        );
    }

    /**
     * Whether the price is more than the items cost today, so the package cannot be billed.
     */
    public function isPricedAboveTotal(): bool
    {
        return $this->packagePrice !== null && $this->packagePrice > $this->totalAmount;
    }
}

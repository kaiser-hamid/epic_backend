<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\TestCatalog\Enums\DiscountGroup;

/**
 * A discount policy's rate per discount group, in basis points. A group without a rate, and an item without a
 * group, is not discounted.
 */
final readonly class DiscountRates
{
    /**
     * @param  array<string, int>  $rates  discount group value => basis points; groups without a rate are left out
     */
    public function __construct(private array $rates) {}

    /**
     * From a `sh_discount_policies` row's `*_bp` columns.
     *
     * @param  array<string, mixed>  $row
     */
    public static function fromRow(array $row): self
    {
        $rates = [];

        foreach (DiscountGroup::cases() as $group) {
            if (isset($row[$group->rateColumn()])) {
                $rates[$group->value] = (int) $row[$group->rateColumn()];
            }
        }

        return new self($rates);
    }

    public function for(?DiscountGroup $group): int
    {
        return $group === null ? 0 : ($this->rates[$group->value] ?? 0);
    }

    /**
     * @return array<string, int> discount group value => basis points, as snapshotted on the bill
     */
    public function toArray(): array
    {
        return $this->rates;
    }
}

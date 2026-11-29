<?php

namespace Modules\Shared\Billing\Http\Resources;

use Modules\Shared\TestCatalog\Enums\DiscountGroup;

/**
 * A discount policy's rates as the form shows them: every discount group in table order with its percent (0 when
 * the group is not discounted).
 */
final class DiscountRatesResource
{
    /**
     * @param  array<string, int>  $rates  discount group value => basis points
     * @return list<array{discount_group: string, label: string, discount_percent: int|float}>
     */
    public static function make(array $rates): array
    {
        return array_map(fn (DiscountGroup $group): array => [
            'discount_group' => $group->value,
            'label' => $group->label(),
            'discount_percent' => ($rates[$group->value] ?? 0) / 100,
        ], DiscountGroup::cases());
    }
}

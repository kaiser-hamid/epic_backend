<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A discount policy edit (`PUT billing/discount-policies/{id}`): only the rates and the status change here; the
 * code, name, patient type, custom discount, reference and approval are seeded. The rules that depend on the policy
 * are checked by `UpdateDiscountPolicy`.
 *
 * - `rates`: one entry per discount group (`DiscountGroup` value => percent, up to two decimals, 0–100); null or 0 =
 *   the group is not discounted. A custom policy sends no rate above 0.
 */
#[MapName(SnakeCaseMapper::class)]
final class DiscountPolicyData extends Data
{
    /**
     * @param  array<string, int|float|string|null>  $rates
     */
    public function __construct(
        public array $rates,
        public bool $isActive,
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        $groups = array_map(fn (DiscountGroup $group): string => $group->value, DiscountGroup::cases());
        $rules = ['rates' => ['array:'.implode(',', $groups)]];

        foreach ($groups as $group) {
            $rules["rates.{$group}"] = ['present', 'nullable', 'numeric', 'between:0,100', 'multiple_of:0.01'];
        }

        return $rules;
    }

    /**
     * The rate columns to store: basis points per group, null for a group not discounted.
     *
     * @return array<string, int|null>
     */
    public function rateColumns(): array
    {
        $columns = [];

        foreach (DiscountGroup::cases() as $group) {
            $basisPoints = (int) round(((float) ($this->rates[$group->value] ?? 0)) * 100);
            $columns[$group->rateColumn()] = $basisPoints === 0 ? null : $basisPoints;
        }

        return $columns;
    }
}

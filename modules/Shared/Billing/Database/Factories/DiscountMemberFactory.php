<?php

namespace Modules\Shared\Billing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Billing\Enums\DiscountMemberList;
use Modules\Shared\Billing\Models\DiscountMember;

/**
 * An active EHCL employee unless a state says otherwise.
 *
 * @extends Factory<DiscountMember>
 */
final class DiscountMemberFactory extends Factory
{
    protected $model = DiscountMember::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'list' => DiscountMemberList::Staff,
            'code' => fake()->unique()->bothify('EMP-####'),
            'name' => fake()->name(),
            'is_active' => true,
        ];
    }

    public function inList(DiscountMemberList $list): self
    {
        return $this->state(['list' => $list]);
    }
}

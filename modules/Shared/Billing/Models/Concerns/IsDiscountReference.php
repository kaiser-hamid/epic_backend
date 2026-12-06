<?php

namespace Modules\Shared\Billing\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Shared\Billing\Models\Billing;

/**
 * A row of one of the marketing team's discount reference lists (`DiscountReferenceType`): `code`, `name`,
 * `address`, `phone`, `is_active`, soft deleted. A bill links it polymorphically when its discount is given for it.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $address
 * @property string|null $phone
 * @property bool $is_active
 */
trait IsDiscountReference
{
    public function initializeIsDiscountReference(): void
    {
        $this->mergeCasts(['is_active' => 'boolean']);
    }

    /**
     * The bills whose discount was given for this record.
     *
     * @return MorphMany<Billing, $this>
     */
    public function discountedBills(): MorphMany
    {
        return $this->morphMany(Billing::class, 'discount_reference');
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}

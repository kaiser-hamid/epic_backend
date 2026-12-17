<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Database\Factories\CorporateFactory;
use Modules\Shared\Billing\Enums\CorporateScope;
use Modules\Shared\Billing\Models\Concerns\IsDiscountReference;

/**
 * A corporate client, kept by the marketing team under Config > Marketing. Its `scope` says what it is engaged for:
 * the discount reference of the Corporate policy (morph alias `sh.corporate`), the corporate pre-health checkup (exam
 * `groups` and `employees`, Marketing > Corporate Checkups) or both.
 *
 * @property CorporateScope $scope
 */
#[Table('sh_corporates')]
#[Fillable(['code', 'name', 'address', 'phone', 'scope', 'is_active'])]
#[UseFactory(CorporateFactory::class)]
final class Corporate extends Model
{
    /** @use HasFactory<CorporateFactory> */
    use HasFactory, IsDiscountReference, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['scope' => CorporateScope::class];
    }

    /**
     * The company's checkup exam groups.
     *
     * @return HasMany<CorporateCheckupGroup, $this>
     */
    public function groups(): HasMany
    {
        return $this->hasMany(CorporateCheckupGroup::class);
    }

    /**
     * The company's employees on the checkup list.
     *
     * @return HasMany<CorporateEmployee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(CorporateEmployee::class);
    }

    /**
     * Whether the company has anything on its checkup list (groups or employees), so it must keep offering the checkup.
     */
    public function hasCheckupRecords(): bool
    {
        return $this->groups()->withTrashed()->exists() || $this->employees()->withTrashed()->exists();
    }

    /**
     * @param  Builder<self>  $query
     */
    protected function scopeOfferingCheckup(Builder $query): void
    {
        $query->whereIn('scope', CorporateScope::checkupValues());
    }

    /**
     * @param  Builder<self>  $query
     */
    protected function scopeOfferingDiscount(Builder $query): void
    {
        $query->whereIn('scope', CorporateScope::discountValues());
    }
}

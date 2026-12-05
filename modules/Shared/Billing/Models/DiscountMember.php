<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Database\Factories\DiscountMemberFactory;
use Modules\Shared\Billing\Enums\DiscountMemberList;

/**
 * A member of a discount list (an EHCL employee, a lab, a special doctor or ward): the code a bill gives and the name
 * it keeps. Kept by the marketing team.
 */
#[Table('sh_discount_members')]
#[Fillable(['list', 'code', 'name', 'remark', 'is_active'])]
#[UseFactory(DiscountMemberFactory::class)]
final class DiscountMember extends Model
{
    /** @use HasFactory<DiscountMemberFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'list' => DiscountMemberList::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * The active member of the list with the code, ignoring case and surrounding spaces.
     */
    public static function findActive(DiscountMemberList $list, string $code): ?self
    {
        return self::query()
            ->where('list', $list)
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereRaw('upper(code) = ?', [mb_strtoupper(trim($code))]))
            ->first();
    }
}

<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Database\Factories\DirectorShareholderFactory;
use Modules\Shared\Billing\Enums\DirectorShareholderKind;
use Modules\Shared\Billing\Models\Concerns\IsDiscountReference;

/**
 * A director or a shareholder (`kind`): the discount reference of the three Director & Shareholder policies (morph
 * alias `sh.director_shareholder`). Kept by the marketing team under Config > Marketing.
 *
 * @property DirectorShareholderKind $kind
 */
#[Table('sh_director_shareholders')]
#[Fillable(['kind', 'code', 'name', 'address', 'phone', 'is_active'])]
#[UseFactory(DirectorShareholderFactory::class)]
final class DirectorShareholder extends Model
{
    /** @use HasFactory<DirectorShareholderFactory> */
    use HasFactory, IsDiscountReference, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => DirectorShareholderKind::class,
        ];
    }
}

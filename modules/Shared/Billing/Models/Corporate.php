<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Database\Factories\CorporateFactory;
use Modules\Shared\Billing\Models\Concerns\IsDiscountReference;

/**
 * A corporate client: the discount reference of the Corporate policy (morph alias `sh.corporate`). Kept by the
 * marketing team under Config > Marketing.
 */
#[Table('sh_corporates')]
#[Fillable(['code', 'name', 'address', 'phone', 'is_active'])]
#[UseFactory(CorporateFactory::class)]
final class Corporate extends Model
{
    /** @use HasFactory<CorporateFactory> */
    use HasFactory, IsDiscountReference, SoftDeletes;
}

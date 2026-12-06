<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Database\Factories\SisterConcernFactory;
use Modules\Shared\Billing\Models\Concerns\IsDiscountReference;

/**
 * An EPIC sister concern: the discount reference of the Sister Concern policy (morph alias `sh.sister_concern`). Kept
 * by the marketing team under Config > Marketing.
 */
#[Table('sh_sister_concerns')]
#[Fillable(['code', 'name', 'address', 'phone', 'is_active'])]
#[UseFactory(SisterConcernFactory::class)]
final class SisterConcern extends Model
{
    /** @use HasFactory<SisterConcernFactory> */
    use HasFactory, IsDiscountReference, SoftDeletes;
}

<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Database\Factories\LabFactory;
use Modules\Shared\Billing\Models\Concerns\IsDiscountReference;

/**
 * A partner lab: the discount reference of the Lab to Lab policy (morph alias `sh.lab`). Kept by the marketing team
 * under Config > Marketing.
 */
#[Table('sh_labs')]
#[Fillable(['code', 'name', 'address', 'phone', 'is_active'])]
#[UseFactory(LabFactory::class)]
final class Lab extends Model
{
    /** @use HasFactory<LabFactory> */
    use HasFactory, IsDiscountReference, SoftDeletes;
}

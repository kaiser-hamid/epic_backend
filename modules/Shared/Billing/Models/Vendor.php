<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Database\Factories\VendorFactory;
use Modules\Shared\Billing\Models\Concerns\IsDiscountReference;

/**
 * An EPIC vendor or service provider: the discount reference of the Vendor policy (morph alias `sh.vendor`). Kept by
 * the marketing team under Config > Marketing.
 */
#[Table('sh_vendors')]
#[Fillable(['code', 'name', 'address', 'phone', 'is_active'])]
#[UseFactory(VendorFactory::class)]
final class Vendor extends Model
{
    /** @use HasFactory<VendorFactory> */
    use HasFactory, IsDiscountReference, SoftDeletes;
}

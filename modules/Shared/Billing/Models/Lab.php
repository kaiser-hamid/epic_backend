<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Billing\Database\Factories\LabFactory;

/**
 * A partner lab: the discount reference of the Lab to Lab policy (morph alias `sh.lab`). Kept by the marketing team.
 */
#[Table('sh_labs')]
#[Fillable(['code', 'name', 'address', 'phone', 'is_active'])]
#[UseFactory(LabFactory::class)]
final class Lab extends Model
{
    /** @use HasFactory<LabFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * The bills whose discount was given for this lab.
     *
     * @return MorphMany<Billing, $this>
     */
    public function discountedBills(): MorphMany
    {
        return $this->morphMany(Billing::class, 'discount_reference');
    }
}

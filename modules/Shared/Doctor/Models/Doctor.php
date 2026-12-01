<?php

namespace Modules\Shared\Doctor\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Doctor\Database\Factories\DoctorFactory;
use Modules\Shared\Doctor\Policies\DoctorPolicy;

/**
 * A referring doctor, shared by every branch. Active doctors are kept in the `sh_doctors` search index (code and
 * name) for the typo-tolerant doctor picker; index settings live in `config/scout.php`.
 */
#[Table('sh_doctors')]
#[Fillable(['code', 'department_id', 'name', 'degree', 'address', 'phone', 'is_active', 'created_by'])]
#[UseFactory(DoctorFactory::class)]
#[UsePolicy(DoctorPolicy::class)]
final class Doctor extends Model
{
    /** @use HasFactory<DoctorFactory> */
    use HasFactory, Searchable, SoftDeletes;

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
     * @return BelongsTo<DoctorDepartment, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(DoctorDepartment::class, 'department_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array{id: int, code: string, name: string}
     */
    public function toSearchableArray(): array
    {
        return [
            'id' => (int) $this->id,
            'code' => $this->code,
            'name' => $this->name,
        ];
    }

    /**
     * Only active doctors can be picked, so an inactive one leaves the index.
     */
    public function shouldBeSearchable(): bool
    {
        return $this->is_active !== false;
    }
}

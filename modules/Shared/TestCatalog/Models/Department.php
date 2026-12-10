<?php

namespace Modules\Shared\TestCatalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\TestCatalog\Database\Factories\DepartmentFactory;
use Modules\Shared\TestCatalog\Enums\DepartmentKind;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * A department of one test type (Test Type › Department › Test Item). Its kind decides whether its items open the
 * test type module's record (`process`) or are charges only (`charge`). Its two-letter `numbering_code` starts its
 * test item codes (`BC001`, see `ExamCode`).
 */
#[Table('sh_departments')]
#[Fillable(['code', 'numbering_code', 'name', 'test_type', 'kind', 'is_active'])]
#[UseFactory(DepartmentFactory::class)]
final class Department extends Model
{
    /** @use HasFactory<DepartmentFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The code of the Service Charges department, which holds the urgent delivery items.
     */
    public const string SERVICE_CHARGES = 'SERV';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'test_type' => TestType::class,
            'kind' => DepartmentKind::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<TestItem, $this>
     */
    public function testItems(): HasMany
    {
        return $this->hasMany(TestItem::class, 'department_id');
    }

    /**
     * Its room in each branch (non-lab departments).
     *
     * @return HasMany<DepartmentRoom, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(DepartmentRoom::class, 'department_id');
    }
}

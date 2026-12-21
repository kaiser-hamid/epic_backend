<?php

namespace Modules\Shared\TestCatalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Patient\Enums\Gender;
use Modules\Shared\TestCatalog\Database\Factories\TestItemFactory;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Enums\DepartmentKind;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Enums\ReportType;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Enums\TestType;

/**
 * A billable test or charge (Test Type › Department › Test Item). Its test type and department kind are its
 * department's; its item kind (exam, urgent delivery item…) is its own.
 */
#[Table('sh_test_items')]
#[Fillable([
    'department_id', 'code', 'name', 'short_name', 'kind', 'department_name', 'discount_group', 'rate', 'old_rate',
    'discount_rate_bp', 'discount_not_allowed', 'normal_delivery_hours', 'urgent_delivery_hours', 'gender', 'urgent_min_lines', 'urgent_max_lines',
    'sample_type_id', 'collect_individually', 'collect_needle_individually', 'collection_times',
    'min_collection_volume', 'collection_instructions', 'report_type', 'report_group_id', 'consumable_type',
    'is_child', 'is_active',
])]
#[UseFactory(TestItemFactory::class)]
final class TestItem extends Model
{
    /** @use HasFactory<TestItemFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => TestItemKind::class,
            'discount_group' => DiscountGroup::class,
            'gender' => Gender::class,
            'report_type' => ReportType::class,
            'consumable_type' => ConsumableType::class,
            'discount_not_allowed' => 'boolean',
            'collect_individually' => 'boolean',
            'collect_needle_individually' => 'boolean',
            'collection_times' => 'integer',
            'is_child' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id')->withTrashed();
    }

    /**
     * Its service items (legacy Default Service): the tubes and needles it is collected with, in order, inactive
     * ones included.
     *
     * @return HasMany<TestItemServiceItem, $this>
     */
    public function serviceItems(): HasMany
    {
        return $this->hasMany(TestItemServiceItem::class, 'test_item_id')->orderBy('position');
    }

    /**
     * Its active service items, in order: the tubes and needles billing and Lab use.
     *
     * @return HasMany<TestItemServiceItem, $this>
     */
    public function activeServiceItems(): HasMany
    {
        return $this->serviceItems()->where('is_active', true);
    }

    /**
     * @return BelongsTo<SampleType, $this>
     */
    public function sampleType(): BelongsTo
    {
        return $this->belongsTo(SampleType::class, 'sample_type_id');
    }

    /**
     * @return BelongsTo<ReportGroup, $this>
     */
    public function reportGroup(): BelongsTo
    {
        return $this->belongsTo(ReportGroup::class, 'report_group_id');
    }

    /**
     * Its sample collections (legacy Extra Exam), in order, inactive ones included.
     *
     * @return HasMany<TestItemCollection, $this>
     */
    public function collections(): HasMany
    {
        return $this->hasMany(TestItemCollection::class, 'test_item_id')->orderBy('position');
    }

    /**
     * Its active sample collections, in order: billing and Lab collect the exam as these when it has any.
     *
     * @return HasMany<TestItemCollection, $this>
     */
    public function activeCollections(): HasMany
    {
        return $this->collections()->where('is_active', true);
    }

    /**
     * Whether the exam is a group of exams (legacy Panel Item, e.g. GTT): its active sample collections list another
     * exam. An exam that lists only itself (to set its collection sequence) is single. Needs `activeCollections`
     * loaded.
     */
    public function isPanel(): bool
    {
        return $this->activeCollections->contains(fn (TestItemCollection $row): bool => $row->part_item_id !== $this->id);
    }

    /**
     * Needs `department` loaded.
     */
    public function testType(): TestType
    {
        return $this->department->test_type;
    }

    /**
     * Whether the item opens its test type module's record (its department is a `process` one). Needs `department`
     * loaded.
     */
    public function opensRecord(): bool
    {
        return $this->department->kind === DepartmentKind::Process;
    }
}

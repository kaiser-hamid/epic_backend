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
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\DepartmentKind;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Enums\NeedleRequirement;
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
    'container_item_id', 'sample_type_id', 'collection_time_id', 'collect_individually', 'needle', 'report_type',
    'report_group_id', 'consumable_role', 'is_active',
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
            'needle' => NeedleRequirement::class,
            'report_type' => ReportType::class,
            'consumable_role' => ConsumableRole::class,
            'discount_not_allowed' => 'boolean',
            'collect_individually' => 'boolean',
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
     * The tube or container an exam's sample is collected in (a `consumable` with role `container`).
     *
     * @return BelongsTo<TestItem, $this>
     */
    public function container(): BelongsTo
    {
        return $this->belongsTo(TestItem::class, 'container_item_id')->withTrashed();
    }

    /**
     * @return BelongsTo<SampleType, $this>
     */
    public function sampleType(): BelongsTo
    {
        return $this->belongsTo(SampleType::class, 'sample_type_id');
    }

    /**
     * The later draw the exam is taken at; null = the first draw.
     *
     * @return BelongsTo<CollectionTime, $this>
     */
    public function collectionTime(): BelongsTo
    {
        return $this->belongsTo(CollectionTime::class, 'collection_time_id');
    }

    /**
     * @return BelongsTo<ReportGroup, $this>
     */
    public function reportGroup(): BelongsTo
    {
        return $this->belongsTo(ReportGroup::class, 'report_group_id');
    }

    /**
     * Its sample collections, in order. An exam with any is a panel (GTT), collected as these.
     *
     * @return HasMany<TestItemCollection, $this>
     */
    public function collections(): HasMany
    {
        return $this->hasMany(TestItemCollection::class, 'test_item_id')->orderBy('position');
    }

    /**
     * Whether the exam is made of other exams (legacy Panel Item): it has sample collections. Needs `collections`
     * loaded.
     */
    public function isPanel(): bool
    {
        return $this->collections->isNotEmpty();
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

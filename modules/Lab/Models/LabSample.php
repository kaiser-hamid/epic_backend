<?php

namespace Modules\Lab\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Lab\Enums\LabSampleStatus;
use Modules\Lab\Policies\LabSamplePolicy;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\TestCatalog\Models\CollectionTime;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A tube: one LAB No barcode, the exams of one department, container, sample type and collection time (or one exam
 * in its own tube), collected at once.
 */
#[Table('lab_samples')]
#[UsePolicy(LabSamplePolicy::class)]
#[Fillable([
    'lab_order_id', 'lab_no', 'department_id', 'sample_type_id', 'container_item_id', 'collection_time_id', 'own_tube',
    'split_from_id', 'status', 'collected_at', 'collected_by', 'collection_key',
])]
final class LabSample extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'own_tube' => 'boolean',
            'status' => LabSampleStatus::class,
            'collected_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<LabOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class, 'lab_order_id');
    }

    /**
     * @return HasMany<LabTest, $this>
     */
    public function tests(): HasMany
    {
        return $this->hasMany(LabTest::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<SampleType, $this>
     */
    public function sampleType(): BelongsTo
    {
        return $this->belongsTo(SampleType::class);
    }

    /**
     * @return BelongsTo<TestItem, $this>
     */
    public function container(): BelongsTo
    {
        return $this->belongsTo(TestItem::class, 'container_item_id')->withTrashed();
    }

    /**
     * @return BelongsTo<CollectionTime, $this>
     */
    public function collectionTime(): BelongsTo
    {
        return $this->belongsTo(CollectionTime::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function splitFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'split_from_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }
}

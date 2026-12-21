<?php

namespace Modules\Shared\TestCatalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Shared\TestCatalog\Database\Factories\ReportGroupFactory;

/**
 * A report page that exams share: a bill's Group Report exams of one group print together, under `report_header`.
 */
#[Table('sh_report_groups')]
#[Fillable(['name', 'report_header', 'sort_order', 'is_active'])]
#[UseFactory(ReportGroupFactory::class)]
final class ReportGroup extends Model
{
    /** @use HasFactory<ReportGroupFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return HasMany<TestItem, $this>
     */
    public function testItems(): HasMany
    {
        return $this->hasMany(TestItem::class, 'report_group_id');
    }
}

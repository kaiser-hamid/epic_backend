<?php

namespace Modules\Shared\TestCatalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Shared\TestCatalog\Database\Factories\SampleTypeFactory;

/**
 * A specimen an exam's sample is (Blood, Urine…), coded `S0001` (`MasterCode`). Exams share a tube only when their
 * sample type is the same.
 */
#[Table('sh_sample_types')]
#[Fillable(['code', 'name', 'is_active'])]
#[UseFactory(SampleTypeFactory::class)]
final class SampleType extends Model
{
    /** @use HasFactory<SampleTypeFactory> */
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
        return $this->hasMany(TestItem::class, 'sample_type_id');
    }
}

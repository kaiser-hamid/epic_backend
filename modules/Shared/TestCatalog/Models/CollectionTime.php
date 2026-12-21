<?php

namespace Modules\Shared\TestCatalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\TestCatalog\Database\Factories\CollectionTimeFactory;

/**
 * A later draw ("2 hrs after 75 gm glucose"), `minutes_after` the first draw (null when not fixed). The first draw has
 * no row: an exam or sample collection without one is taken then. A bill takes one needle per collection time it
 * draws blood at.
 */
#[Table('sh_collection_times')]
#[Fillable(['name', 'minutes_after', 'sort_order', 'is_active'])]
#[UseFactory(CollectionTimeFactory::class)]
final class CollectionTime extends Model
{
    /** @use HasFactory<CollectionTimeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}

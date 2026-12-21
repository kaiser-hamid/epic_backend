<?php

namespace Modules\Shared\TestCatalog\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One sample collection of a panel exam: the exam collected (`part_item_id`), when (`collection_time_id`, null = the
 * first draw) and whether it takes its own tube (`own_tube`, legacy SCI).
 */
#[MapName(SnakeCaseMapper::class)]
final class ExamCollectionData extends Data
{
    public function __construct(
        #[Exists('sh_test_items', 'id', withoutTrashed: true)]
        public int $partItemId,
        public bool $ownTube = false,
        #[Exists('sh_collection_times', 'id')]
        public ?int $collectionTimeId = null,
    ) {}
}

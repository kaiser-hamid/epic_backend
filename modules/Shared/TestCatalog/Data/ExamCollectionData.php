<?php

namespace Modules\Shared\TestCatalog\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One sample collection of an exam (legacy Extra Exam row): the exam collected (`part_item_id`), at which collection
 * sequence (`sequence`, legacy SCN, 1 = the first draw), whether it takes its own tube (`own_tube`, legacy SCI) and
 * whether it counts (`is_active`; an inactive row is kept but ignored).
 */
#[MapName(SnakeCaseMapper::class)]
final class ExamCollectionData extends Data
{
    public function __construct(
        #[Exists('sh_test_items', 'id', withoutTrashed: true)]
        public int $partItemId,
        #[Between(1, 9)]
        public int $sequence = 1,
        public bool $ownTube = false,
        public bool $isActive = true,
    ) {}
}

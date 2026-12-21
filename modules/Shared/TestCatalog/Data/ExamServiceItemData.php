<?php

namespace Modules\Shared\TestCatalog\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One service item of an exam (legacy Default Service row): a tube or needle (`service_item_id`) and whether it
 * counts (`is_active`; an inactive row is kept but ignored).
 */
#[MapName(SnakeCaseMapper::class)]
final class ExamServiceItemData extends Data
{
    public function __construct(
        #[Exists('sh_test_items', 'id', withoutTrashed: true)]
        public int $serviceItemId,
        public bool $isActive = true,
    ) {}
}

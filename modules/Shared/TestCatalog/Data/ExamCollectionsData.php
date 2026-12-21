<?php

namespace Modules\Shared\TestCatalog\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Present;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Additional Settings > Sample Collections of an exam (`PUT catalog/test-items/{id}/settings/collections`): the whole
 * list, in order. Any makes the exam a panel, collected as these; an empty list makes it a single exam again.
 * Checked by `ExamSettingsAttributes`.
 */
#[MapName(SnakeCaseMapper::class)]
final class ExamCollectionsData extends Data
{
    /**
     * @param  list<ExamCollectionData>  $collections
     */
    public function __construct(
        #[DataCollectionOf(ExamCollectionData::class), Present, Max(20)]
        public array $collections,
    ) {}
}

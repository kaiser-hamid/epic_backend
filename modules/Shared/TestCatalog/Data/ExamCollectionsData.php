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
 * list, in order. An exam with active rows is collected as those: listing other exams makes it a group of exams
 * (panel, e.g. GTT), listing only itself sets its collection sequence. An empty list makes it a single exam drawn
 * first again. Checked by `ExamSettingsAttributes`.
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

<?php

namespace Modules\Shared\TestCatalog\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Present;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Additional Settings > Vacuette & Needle of an exam (legacy Default Service; `PUT
 * catalog/test-items/{id}/settings/vacuette`), all fields every time: whether it takes its own tube
 * (`collect_individually`) and its own needle (`collect_needle_individually`), how many times it is drawn
 * (`collection_times`, the highest sequence its sample collections may use; null = nothing is collected) and its service items, the tubes and
 * needles it is collected with (`service_items`, the whole list in order; no active tube = the patient brings the
 * sample, no active needle = none is drawn). Checked by `ExamSettingsAttributes`.
 */
#[MapName(SnakeCaseMapper::class)]
final class ExamVacuetteData extends Data
{
    /**
     * @param  list<ExamServiceItemData>  $serviceItems
     */
    public function __construct(
        public bool $collectIndividually,
        public bool $collectNeedleIndividually,
        #[Present, Between(1, 9)]
        public ?int $collectionTimes,
        #[DataCollectionOf(ExamServiceItemData::class), Present, Max(20)]
        public array $serviceItems,
    ) {}
}

<?php

namespace Modules\Shared\TestCatalog\Data;

use Modules\Shared\TestCatalog\Enums\NeedleRequirement;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Additional Settings > Vacuette & Needle of an exam (`PUT catalog/test-items/{id}/settings/vacuette`), all fields
 * every time: its tube (`container_item_id`, null = none), whether it takes its own tube (`collect_individually`), its
 * needle (none, shared per collection time, separate) and when it is drawn (`collection_time_id`, null = the first
 * draw). Checked by `ExamSettingsAttributes`.
 */
#[MapName(SnakeCaseMapper::class)]
final class ExamVacuetteData extends Data
{
    public function __construct(
        public bool $collectIndividually,
        public NeedleRequirement $needle,
        #[Exists('sh_test_items', 'id', withoutTrashed: true)]
        public ?int $containerItemId = null,
        #[Exists('sh_collection_times', 'id')]
        public ?int $collectionTimeId = null,
    ) {}
}

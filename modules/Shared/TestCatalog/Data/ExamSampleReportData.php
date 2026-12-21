<?php

namespace Modules\Shared\TestCatalog\Data;

use Modules\Shared\TestCatalog\Enums\ReportType;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Additional Settings > Sample & Report of an exam (`PUT catalog/test-items/{id}/settings/sample-report`), all fields
 * every time: the specimen (`sample_type_id`, null = not set), what the phlebotomist sees on Sample Collection
 * (`min_collection_volume` such as "2 ml", `collection_instructions`) and the report page (`report_type`;
 * `report_group_id` exactly for a Group Report). Checked by `ExamSettingsAttributes`.
 */
#[MapName(SnakeCaseMapper::class)]
final class ExamSampleReportData extends Data
{
    public function __construct(
        public ReportType $reportType,
        #[Exists('sh_sample_types', 'id')]
        public ?int $sampleTypeId = null,
        #[Exists('sh_report_groups', 'id')]
        public ?int $reportGroupId = null,
        #[Max(50)]
        public ?string $minCollectionVolume = null,
        #[Max(1000)]
        public ?string $collectionInstructions = null,
    ) {}
}

<?php

namespace Modules\Shared\TestCatalog\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A report group (`POST` / `PUT catalog/report-groups[/{id}]`), all fields every time: the shared page's
 * `report_header` ("BIOCHEMISTRY REPORT") and `sort_order` (the order of a bill's pages). The name is unique (case
 * ignored, `ReportGroupAttributes`).
 */
#[MapName(SnakeCaseMapper::class)]
final class ReportGroupData extends Data
{
    public function __construct(
        #[Max(100)]
        public string $name,
        public bool $isActive,
        #[Max(150)]
        public ?string $reportHeader = null,
        #[Between(0, 999)]
        public int $sortOrder = 0,
    ) {}
}

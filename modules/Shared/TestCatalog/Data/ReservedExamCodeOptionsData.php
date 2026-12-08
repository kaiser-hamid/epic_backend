<?php

namespace Modules\Shared\TestCatalog\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * `?department_id=` (required) and `?search=` of the Add exam form's reserved code dropdown.
 */
#[MapName(SnakeCaseMapper::class)]
final class ReservedExamCodeOptionsData extends Data
{
    public function __construct(
        #[Exists('sh_departments', 'id', withoutTrashed: true)]
        public int $departmentId,
        #[Max(30)]
        public ?string $search = null,
    ) {}
}

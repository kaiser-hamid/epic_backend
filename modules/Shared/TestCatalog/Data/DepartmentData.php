<?php

namespace Modules\Shared\TestCatalog\Data;

use Modules\Shared\TestCatalog\Enums\DepartmentKind;
use Modules\Shared\TestCatalog\Enums\TestType;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A department of the test catalog (`POST` / `PUT catalog/departments[/{id}]`), all fields every time. `code` and
 * `numbering_code` (two letters, the start of its test item codes) are set on create and never change; `test_type`
 * and `kind` can change only while no test item is under the department (checked by `DepartmentAttributes`).
 */
#[MapName(SnakeCaseMapper::class)]
final class DepartmentData extends Data
{
    public function __construct(
        #[Max(20), Regex('/^[A-Za-z0-9][A-Za-z0-9\-_.]*$/')]
        public string $code,
        #[Regex('/^[A-Za-z]{2}$/')]
        public string $numberingCode,
        #[Max(100)]
        public string $name,
        public TestType $testType,
        public DepartmentKind $kind,
        public bool $isActive,
    ) {}
}

<?php

namespace Modules\Lab\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The exams (`lab_tests.id`) of a bill's pending tubes to split: those of one tube move together onto a new LAB No.
 */
#[MapName(SnakeCaseMapper::class)]
final class SplitLabSamplesData extends Data
{
    /**
     * @param  list<int>  $testIds
     */
    public function __construct(
        #[Min(1), Max(100)]
        public array $testIds,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return ['test_ids.*' => ['integer', 'distinct']];
    }
}

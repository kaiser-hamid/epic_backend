<?php

namespace Modules\Lab\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The collected tubes of one bill whose labels to print (Label, Label (All)), in print order. A reprint needs `reprint_reason`.
 */
#[MapName(SnakeCaseMapper::class)]
final class PrintLabSampleLabelsData extends Data
{
    /**
     * @param  list<int>  $sampleIds
     */
    public function __construct(
        #[Min(1), Max(100)]
        public array $sampleIds,
        #[Max(500)]
        public ?string $reprintReason = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return ['sample_ids.*' => ['integer', 'distinct']];
    }
}

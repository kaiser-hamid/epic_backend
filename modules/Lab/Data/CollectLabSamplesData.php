<?php

namespace Modules\Lab\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The ticked pending tubes of one bill (Coll.), all or some of them. `idempotency_key`: one UUID per Collect press;
 * resubmitting it returns the same tubes collected.
 */
#[MapName(SnakeCaseMapper::class)]
final class CollectLabSamplesData extends Data
{
    /**
     * @param  list<int>  $sampleIds
     */
    public function __construct(
        #[Uuid]
        public string $idempotencyKey,
        #[Min(1), Max(100)]
        public array $sampleIds,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return ['sample_ids.*' => ['integer', 'distinct']];
    }
}

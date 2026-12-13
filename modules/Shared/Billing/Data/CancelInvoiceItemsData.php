<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Support\Validation\ValidationContext;

/**
 * Post Order Exam Cancel: the bill lines to take off (`item_ids`, any active line of the bill: exams, needles, tubes,
 * the urgent delivery item) and the required reason, kept on each line and in the bill's history.
 */
#[MapName(SnakeCaseMapper::class)]
final class CancelInvoiceItemsData extends Data
{
    /**
     * @param  list<int>  $itemIds
     */
    public function __construct(
        #[Min(1), Max(100)]
        public array $itemIds,
        #[Min(3), Max(500)]
        public string $reason,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(ValidationContext $context): array
    {
        return [
            'item_ids.*' => ['integer', 'distinct'],
        ];
    }
}

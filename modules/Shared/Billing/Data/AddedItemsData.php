<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The exams an Exam Add form lists, for its quote and its Add Vacuette.
 */
#[MapName(SnakeCaseMapper::class)]
final class AddedItemsData extends Data
{
    /**
     * @param  list<InvoiceItemData>  $items
     */
    public function __construct(
        #[DataCollectionOf(InvoiceItemData::class), Min(1), Max(100)]
        public array $items,
    ) {}
}

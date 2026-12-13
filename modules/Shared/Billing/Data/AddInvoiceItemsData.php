<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Post Order Exam Add. `items` as on a new bill (needles and tubes from the form's Add Vacuette for the new exams);
 * `paid_amount` is the cash taken now, in paisa (0 leaves it all due where the patient type allows a due); `reason` is
 * an optional note kept in the bill's history.
 */
#[MapName(SnakeCaseMapper::class)]
final class AddInvoiceItemsData extends Data
{
    /**
     * @param  list<InvoiceItemData>  $items
     */
    public function __construct(
        #[Uuid]
        public string $idempotencyKey,
        #[DataCollectionOf(InvoiceItemData::class), Min(1), Max(100)]
        public array $items,
        #[Min(0)]
        public int $paidAmount = 0,
        #[Max(500)]
        public ?string $reason = null,
    ) {}
}

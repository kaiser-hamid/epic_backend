<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentProvider;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\ProhibitedUnless;
use Spatie\LaravelData\Attributes\Validation\RequiredIf;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Post Order Exam Add. `items` as on a new bill (needles and tubes from the form's Add Vacuette for the new exams);
 * `paid_amount` is what is taken now, in paisa (0 leaves it all due where the patient type allows a due), in cash or by
 * Other Payment, which needs its `payment_provider` and `transaction_id` (only it takes them) and more than 0 paid;
 * `reason` is an optional note kept in the bill's history.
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
        /** No default, or laravel-data would skip its rules when it is left out. */
        #[RequiredIf('payment_method', PaymentMethod::Other->value), ProhibitedUnless('payment_method', PaymentMethod::Other->value)]
        public ?PaymentProvider $paymentProvider,
        #[RequiredIf('payment_method', PaymentMethod::Other->value), ProhibitedUnless('payment_method', PaymentMethod::Other->value), Max(100)]
        public ?string $transactionId,
        #[Min(0)]
        public int $paidAmount = 0,
        public PaymentMethod $paymentMethod = PaymentMethod::Cash,
        #[Max(500)]
        public ?string $reason = null,
    ) {}
}

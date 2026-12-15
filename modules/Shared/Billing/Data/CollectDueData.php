<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentProvider;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\ProhibitedUnless;
use Spatie\LaravelData\Attributes\Validation\RequiredIf;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Due Collection: the amount taken (`amount`, paisa), in cash or by Other Payment, and the payment remarks. An Other
 * Payment needs its `payment_provider` and `transaction_id`, which only it takes. `idempotency_key` is one UUID per
 * collection on the form; resubmitting it returns the bill without taking the money again.
 */
#[MapName(SnakeCaseMapper::class)]
final class CollectDueData extends Data
{
    public function __construct(
        #[Uuid]
        public string $idempotencyKey,
        #[Min(1)]
        public int $amount,
        /** No default, or laravel-data would skip its rules when it is left out. */
        #[RequiredIf('payment_method', PaymentMethod::Other->value), ProhibitedUnless('payment_method', PaymentMethod::Other->value)]
        public ?PaymentProvider $paymentProvider,
        #[RequiredIf('payment_method', PaymentMethod::Other->value), ProhibitedUnless('payment_method', PaymentMethod::Other->value), Max(100)]
        public ?string $transactionId,
        public PaymentMethod $paymentMethod = PaymentMethod::Cash,
        #[Max(500)]
        public ?string $remarks = null,
    ) {}
}

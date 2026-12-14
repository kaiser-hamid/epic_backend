<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\ArrayType;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Support\Validation\ValidationContext;

/**
 * Which copies of the bill to print or preview (Money Receipt's copy selection), by key: `customer`, `lab`,
 * `department:{id}` (`GET billing/invoices/{id}/copies`). Left out, every copy prints.
 */
#[MapName(SnakeCaseMapper::class)]
final class InvoiceCopiesData extends Data
{
    /**
     * @param  list<string>|null  $copies
     */
    public function __construct(
        #[ArrayType, Min(1)]
        public ?array $copies = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(ValidationContext $context): array
    {
        return [
            'copies.*' => ['string', 'distinct', 'regex:/^(customer|lab|department:\d+)$/'],
        ];
    }
}

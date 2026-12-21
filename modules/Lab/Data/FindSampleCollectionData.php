<?php

namespace Modules\Lab\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\RequiredWithout;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A scanned or typed invoice number or LAB No (one of them).
 */
#[MapName(SnakeCaseMapper::class)]
final class FindSampleCollectionData extends Data
{
    public function __construct(
        #[RequiredWithout('lab_no'), Max(30)]
        public ?string $invoiceNo = null,
        #[RequiredWithout('invoice_no'), Max(30)]
        public ?string $labNo = null,
    ) {}
}

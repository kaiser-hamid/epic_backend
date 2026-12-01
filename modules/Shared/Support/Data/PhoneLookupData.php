<?php

namespace Modules\Shared\Support\Data;

use Modules\Shared\Support\Validation\MobileNumber;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * `?phone=` of a lookup that pre-fills a form with a returning person: a full mobile number, matched exactly.
 */
#[MapName(SnakeCaseMapper::class)]
final class PhoneLookupData extends Data
{
    public function __construct(
        #[MobileNumber]
        public string $phone,
    ) {}
}

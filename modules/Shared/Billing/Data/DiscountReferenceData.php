<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * An entry of a Config > Marketing list (`POST` / `PUT marketing/{list}[/{id}]`), all fields every time.
 *
 * - `code`: letters, digits, `-`, `_`, `/`; stored in upper case, unique within the list (deleted entries included).
 * - `kind`: required on the lists with kinds (directors & shareholders: `director` / `shareholder`; special doctors &
 *   wards: `doctor` / `ward`), refused on the others; checked by `DiscountReferenceAttributes`.
 * - `phone`: a mobile or a landline number.
 * - `is_active`: the status; only an active entry can be picked on a bill.
 */
#[MapName(SnakeCaseMapper::class)]
final class DiscountReferenceData extends Data
{
    public function __construct(
        #[Max(30), Regex('/^[A-Za-z0-9][A-Za-z0-9\-_\/]*$/')]
        public string $code,
        #[Max(150)]
        public string $name,
        public bool $isActive,
        #[Max(30)]
        public ?string $kind = null,
        #[Max(255)]
        public ?string $address = null,
        #[Max(20), Regex('/^\+?[0-9][0-9\- ]{4,19}$/')]
        public ?string $phone = null,
    ) {}
}

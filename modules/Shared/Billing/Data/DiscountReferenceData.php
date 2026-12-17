<?php

namespace Modules\Shared\Billing\Data;

use Modules\Shared\Billing\Enums\CorporateScope;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * An entry of a Config > Marketing list (`POST` / `PUT marketing/{list}[/{id}]`), all fields every time. The code is
 * not sent: it is generated on create (`DiscountReferenceCode`) and never changes.
 *
 * - `kind`: required on the lists with kinds (directors & shareholders: `director` / `shareholder`; special doctors &
 *   wards: `doctor` / `ward`), refused on the others; checked by `DiscountReferenceAttributes`.
 * - `scope`: required on the corporates list (what the corporate is engaged for: `discount`, `pre_health_checkup`,
 *   `both`), refused on the others; checked by `DiscountReferenceAttributes`.
 * - `phone`: a mobile or a landline number.
 * - `is_active`: the status; only an active entry can be picked on a bill.
 */
#[MapName(SnakeCaseMapper::class)]
final class DiscountReferenceData extends Data
{
    public function __construct(
        #[Max(150)]
        public string $name,
        public bool $isActive,
        #[Max(30)]
        public ?string $kind = null,
        #[Max(255)]
        public ?string $address = null,
        #[Max(20), Regex('/^\+?[0-9][0-9\- ]{4,19}$/')]
        public ?string $phone = null,
        public ?CorporateScope $scope = null,
    ) {}
}

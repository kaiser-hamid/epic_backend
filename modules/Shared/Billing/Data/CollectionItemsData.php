<?php

namespace Modules\Shared\Billing\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\BeforeOrEqual;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Prohibits;
use Spatie\LaravelData\Attributes\WithCast;
use Spatie\LaravelData\Casts\DateTimeInterfaceCast;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The bill's lines and the patient's age, sent by the form's Add Vacuette to learn the needles and containers the
 * tests need. Needle and container lines already on the form may be sent too; they are ignored.
 *
 * The age picks the needle (the butterfly one under 1 year): `patient_id` for a returning patient, or the new
 * patient's `patient_date_of_birth` / `patient_age_years` as typed. Left out, the normal needle is given.
 */
#[MapName(SnakeCaseMapper::class)]
final class CollectionItemsData extends Data
{
    /**
     * @param  list<InvoiceItemData>  $items
     */
    public function __construct(
        #[DataCollectionOf(InvoiceItemData::class), Min(1)]
        public array $items,
        #[Exists('sh_patient_master', 'id', withoutTrashed: true), Prohibits('patient_age_years')]
        public ?int $patientId = null,
        #[Between(0, 150)]
        public ?int $patientAgeYears = null,
        #[WithCast(DateTimeInterfaceCast::class, format: 'Y-m-d'), BeforeOrEqual('today'), Prohibits('patient_id')]
        public ?CarbonImmutable $patientDateOfBirth = null,
    ) {}
}

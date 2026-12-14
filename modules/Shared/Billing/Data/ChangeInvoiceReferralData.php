<?php

namespace Modules\Shared\Billing\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Different;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\ProhibitedIf;
use Spatie\LaravelData\Attributes\Validation\RequiredUnless;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Post Order Referral Change: the bill's referring doctor, or self referral (never both), and the optional second
 * doctor (none on a self referral), as on the bill form; `reason` is required. The marketing staff reference is not
 * changed here (staff: Order Update). A doctor newly put on the bill must be active (`ChangeInvoiceReferral`); one the
 * bill already has may stay after being deactivated.
 */
#[MapName(SnakeCaseMapper::class)]
final class ChangeInvoiceReferralData extends Data
{
    public function __construct(
        #[RequiredUnless('is_self_referral', 'true'), ProhibitedIf('is_self_referral', 'true'), Exists('sh_doctors', 'id')]
        public ?int $doctorId,
        public bool $isSelfReferral,
        #[ProhibitedIf('is_self_referral', 'true'), Different('doctor_id'), Exists('sh_doctors', 'id')]
        public ?int $secondDoctorId,
        #[Max(500)]
        public string $reason,
    ) {}
}

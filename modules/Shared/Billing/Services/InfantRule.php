<?php

namespace Modules\Shared\Billing\Services;

use Carbon\CarbonInterface;

/**
 * Whether a patient is an infant (under 1 year) on the bill's day, so a bill's needle is the butterfly one
 * (decided 2026-12-06). The date of birth decides when known, else the age in years typed at registration.
 * An unknown age (a quote sent before the patient is filled in) counts as not an infant.
 */
final class InfantRule
{
    private const int UNDER_YEARS = 1;

    public function applies(?int $ageYears, ?CarbonInterface $dateOfBirth, CarbonInterface $on): bool
    {
        if ($dateOfBirth !== null) {
            return $dateOfBirth->toImmutable()->startOfDay()->diff($on->toImmutable()->startOfDay())->y < self::UNDER_YEARS;
        }

        return $ageYears !== null && $ageYears < self::UNDER_YEARS;
    }
}

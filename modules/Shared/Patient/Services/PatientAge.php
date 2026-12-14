<?php

namespace Modules\Shared\Patient\Services;

use Carbon\CarbonImmutable;

/**
 * Keeps a patient's age and date of birth consistent, for registration and Patient Demography alike: a given date of
 * birth wins and the age is derived from it; otherwise the date of birth is back-calculated from the typed age
 * (missing months and days count as 0). Both are always stored.
 */
final class PatientAge
{
    /**
     * @return array{age_years: ?int, age_months: ?int, age_days: ?int, date_of_birth: CarbonImmutable}
     */
    public function resolve(?CarbonImmutable $dateOfBirth, ?int $years, ?int $months, ?int $days): array
    {
        $today = CarbonImmutable::today();

        if ($dateOfBirth === null) {
            return [
                'age_years' => $years,
                'age_months' => $months,
                'age_days' => $days,
                'date_of_birth' => $today
                    ->subYearsNoOverflow($years ?? 0)
                    ->subMonthsNoOverflow($months ?? 0)
                    ->subDays($days ?? 0),
            ];
        }

        $dateOfBirth = $dateOfBirth->startOfDay();
        $age = $dateOfBirth->diff($today);

        return ['age_years' => $age->y, 'age_months' => $age->m, 'age_days' => $age->d, 'date_of_birth' => $dateOfBirth];
    }
}

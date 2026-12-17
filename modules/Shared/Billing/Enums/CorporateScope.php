<?php

namespace Modules\Shared\Billing\Enums;

/**
 * What a corporate (`sh_corporates`, kept by the marketing team) is engaged for: the Corporate Patient discount
 * (`Discount`: its employees get the Corporate policy on a general bill), the corporate pre-health checkup
 * (`PreHealthCheckup`: exam groups and an employee list under Marketing > Corporate Checkups, billed on Corp.
 * Pre-health Entry) or both. The discount picker lists only the corporates offering the discount, the checkup screens
 * only those offering the checkup.
 */
enum CorporateScope: string
{
    case Discount = 'discount';
    case PreHealthCheckup = 'pre_health_checkup';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Discount => 'Discount Policy',
            self::PreHealthCheckup => 'Pre-Health Checkup',
            self::Both => 'Both',
        };
    }

    public function offersDiscount(): bool
    {
        return $this !== self::PreHealthCheckup;
    }

    public function offersCheckup(): bool
    {
        return $this !== self::Discount;
    }

    /**
     * The scopes offering the Corporate Patient discount, as stored.
     *
     * @return list<string>
     */
    public static function discountValues(): array
    {
        return array_values(array_map(
            fn (self $scope): string => $scope->value,
            array_filter(self::cases(), fn (self $scope): bool => $scope->offersDiscount()),
        ));
    }

    /**
     * The scopes offering the pre-health checkup, as stored.
     *
     * @return list<string>
     */
    public static function checkupValues(): array
    {
        return array_values(array_map(
            fn (self $scope): string => $scope->value,
            array_filter(self::cases(), fn (self $scope): bool => $scope->offersCheckup()),
        ));
    }
}

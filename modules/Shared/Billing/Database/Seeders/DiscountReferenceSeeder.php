<?php

namespace Modules\Shared\Billing\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\Billing\Enums\DirectorShareholderKind;
use Modules\Shared\Billing\Enums\SpecialDoctorWardKind;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\DirectorShareholder;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\SisterConcern;
use Modules\Shared\Billing\Models\SpecialDoctorWard;
use Modules\Shared\Billing\Models\Vendor;

/**
 * Sample rows of every Config > Marketing list, for development only: the marketing team keeps the real ones. EHCL
 * employees are the staff accounts, seeded with the users. Codes follow the generated format (`COR0001`); entries added
 * on the screen skip them (`DiscountReferenceCode`). Matched on code; re-running leaves an edited row alone.
 */
final class DiscountReferenceSeeder extends Seeder
{
    /**
     * @var array<class-string<Corporate|Lab|Vendor|SisterConcern>, array<string, string>> model => code => name
     */
    private const array LISTS = [
        Corporate::class => [
            'COR0001' => 'Sample Steels Ltd.',
            'COR0002' => 'Sample Shipping Ltd.',
        ],
        Lab::class => [
            'LAB0001' => 'Chattogram Diagnostic Lab',
            'LAB0002' => 'Panchlaish Pathology Centre',
            'LAB0003' => 'Agrabad Medical Lab',
        ],
        Vendor::class => [
            'VEN0001' => 'Medi Supplies Ltd.',
            'VEN0002' => 'Clean Care Services',
        ],
        SisterConcern::class => [
            'SCN0001' => 'Epic Properties Ltd.',
            'SCN0002' => 'Epic Pharma Ltd.',
        ],
    ];

    /**
     * @var array<string, array{0: DirectorShareholderKind, 1: string}> code => kind, name
     */
    private const array DIRECTOR_SHAREHOLDERS = [
        'DSH0001' => [DirectorShareholderKind::Director, 'Sample Director'],
        'DSH0002' => [DirectorShareholderKind::Shareholder, 'Sample Shareholder'],
    ];

    /**
     * @var array<string, array{0: SpecialDoctorWardKind, 1: string}> code => kind, name
     */
    private const array SPECIAL_DOCTOR_WARDS = [
        'SDW0001' => [SpecialDoctorWardKind::Doctor, 'Dr. Sample Physician'],
        'SDW0002' => [SpecialDoctorWardKind::Ward, 'Medical Ward 5 (CMCH)'],
        'SDW0003' => [SpecialDoctorWardKind::Ward, 'Surgery Ward 2 (CMCH)'],
    ];

    public function run(): void
    {
        foreach (self::LISTS as $model => $rows) {
            foreach ($rows as $code => $name) {
                $model::query()->firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
            }
        }

        foreach (self::DIRECTOR_SHAREHOLDERS as $code => [$kind, $name]) {
            DirectorShareholder::query()->firstOrCreate(['code' => $code], ['kind' => $kind, 'name' => $name, 'is_active' => true]);
        }

        foreach (self::SPECIAL_DOCTOR_WARDS as $code => [$kind, $name]) {
            SpecialDoctorWard::query()->firstOrCreate(['code' => $code], ['kind' => $kind, 'name' => $name, 'is_active' => true]);
        }
    }
}

<?php

namespace Modules\Shared\Billing\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\Billing\Enums\SpecialDoctorWardKind;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\SpecialDoctorWard;

/**
 * Sample labs and special doctors / medical wards, for development only: the marketing team keeps the real ones.
 * EHCL employees are the staff accounts, seeded with the users. Matched on code; re-running leaves an edited row alone.
 */
final class DiscountReferenceSeeder extends Seeder
{
    /**
     * @var array<string, string> code => name
     */
    private const array LABS = [
        'LAB001' => 'Chattogram Diagnostic Lab',
        'LAB002' => 'Panchlaish Pathology Centre',
        'LAB003' => 'Agrabad Medical Lab',
    ];

    /**
     * @var array<string, array{0: SpecialDoctorWardKind, 1: string}> code => kind, name
     */
    private const array SPECIAL_DOCTOR_WARDS = [
        'SDW001' => [SpecialDoctorWardKind::Doctor, 'Dr. Sample Physician'],
        'SDW002' => [SpecialDoctorWardKind::Ward, 'Medical Ward 5 (CMCH)'],
        'SDW003' => [SpecialDoctorWardKind::Ward, 'Surgery Ward 2 (CMCH)'],
    ];

    public function run(): void
    {
        foreach (self::LABS as $code => $name) {
            Lab::query()->firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
        }

        foreach (self::SPECIAL_DOCTOR_WARDS as $code => [$kind, $name]) {
            SpecialDoctorWard::query()->firstOrCreate(['code' => $code], ['kind' => $kind, 'name' => $name, 'is_active' => true]);
        }
    }
}

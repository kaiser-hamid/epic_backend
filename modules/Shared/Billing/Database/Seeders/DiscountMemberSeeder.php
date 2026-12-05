<?php

namespace Modules\Shared\Billing\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\Billing\Enums\DiscountMemberList;
use Modules\Shared\Billing\Models\DiscountMember;

/**
 * Sample members of the discount lists, for development only: the marketing team keeps the real lists. Matched on
 * list and code; re-running leaves an edited row alone.
 */
final class DiscountMemberSeeder extends Seeder
{
    /**
     * @var array<string, array<string, string>> list value => code => name
     */
    private const array MEMBERS = [
        'staff' => [
            'EMP-0101' => 'Abdul Karim',
            'EMP-0102' => 'Nasrin Akter',
            'EMP-0103' => 'Mohammad Rafiq',
        ],
        'lab' => [
            'LAB001' => 'Chattogram Diagnostic Lab',
            'LAB002' => 'Panchlaish Pathology Centre',
            'LAB003' => 'Agrabad Medical Lab',
        ],
        'special_doctor' => [
            'SDW001' => 'Dr. Sample Physician',
            'SDW002' => 'Medical Ward 5 (CMCH)',
            'SDW003' => 'Surgery Ward 2 (CMCH)',
        ],
        'thesis' => [
            'TH001' => 'Sample Thesis Student',
        ],
    ];

    public function run(): void
    {
        foreach (self::MEMBERS as $list => $members) {
            foreach ($members as $code => $name) {
                DiscountMember::query()->firstOrCreate(
                    ['list' => DiscountMemberList::from($list), 'code' => $code],
                    ['name' => $name, 'is_active' => true],
                );
            }
        }
    }
}

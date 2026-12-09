<?php

namespace Modules\Shared\TestCatalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\TestCatalog\Models\ReservedExamNumber;

/**
 * The reserved (VIP) numbers of test item codes. Matched on the number, so it is safe to re-run. Run it before
 * `TestItemSeeder` so the demo codes skip them.
 */
final class ReservedExamNumberSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    private const array NUMBERS = [
        '000', '111', '222', '333', '444', '555', '666', '777', '888', '999',
        '100', '200', '300', '400', '500', '600', '700', '800', '900',
        '012', '123', '234', '345', '456', '567', '678', '789',
        '001', '002', '003', '004', '005', '006', '007', '008', '009',
        '101', '202', '303', '404', '505', '606', '707', '808', '909',
        '010', '212', '313', '414', '515', '616', '717', '818', '919',
    ];

    public function run(): void
    {
        foreach (self::NUMBERS as $number) {
            ReservedExamNumber::query()->firstOrCreate(['number' => $number]);
        }
    }
}

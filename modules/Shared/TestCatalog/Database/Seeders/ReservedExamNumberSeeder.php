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
    private const array NUMBERS = ['000', '100', '111', '123', '220', '222'];

    public function run(): void
    {
        foreach (self::NUMBERS as $number) {
            ReservedExamNumber::query()->firstOrCreate(['number' => $number]);
        }
    }
}

<?php

namespace Modules\Shared\TestCatalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;
use RuntimeException;

/**
 * The urgent delivery charges (brief §6) under Service Charges: a bill may carry at most one, and it allows exactly
 * as many urgent exam lines as its range says (D001 exactly 1, D002 exactly 2, D010 3 or more). Never discounted.
 * Needs `DepartmentSeeder`. Matched on `code`, so re-running adds missing items and leaves an edited one alone.
 */
final class UrgentDeliveryItemSeeder extends Seeder
{
    /**
     * @var array<string, array{0: string, 1: int, 2: int, 3: int|null}> code => [name, rate in taka, min urgent lines, max urgent lines (null = no limit)]
     */
    private const array ITEMS = [
        'D001' => ['Urgent Delivery (1 Test)', 50, 1, 1],
        'D002' => ['Urgent Delivery (2 Tests)', 100, 2, 2],
        'D010' => ['Urgent Delivery (3 or More Tests)', 150, 3, null],
    ];

    public function run(): void
    {
        $department = Department::query()->where('code', 'SERV')->first()
            ?? throw new RuntimeException('Department SERV is missing; run DepartmentSeeder first.');

        foreach (self::ITEMS as $code => [$name, $rateInTaka, $minLines, $maxLines]) {
            TestItem::query()->firstOrCreate(['code' => $code], [
                'department_id' => $department->id,
                'department_name' => $department->name,
                'name' => $name,
                'kind' => TestItemKind::UrgentDelivery,
                'discount_group' => null,
                'discount_rate_bp' => 0,
                'discount_not_allowed' => true,
                'rate' => $rateInTaka * 100,
                'urgent_min_lines' => $minLines,
                'urgent_max_lines' => $maxLines,
                'is_active' => true,
            ]);
        }
    }
}

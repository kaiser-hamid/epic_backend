<?php

namespace Modules\Shared\TestCatalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\UrgentDeliveryItemAttributes;
use RuntimeException;

/**
 * The urgent delivery charges (brief §6) under Service Charges, coded from their rate like the ones added on screen
 * (`UrgentDeliveryItemAttributes`): a bill may carry at most one, and it allows exactly as many urgent exam lines as
 * its range says (DC050 exactly 1, DC100 exactly 2, DC150 3 or more). Never discounted. Needs `DepartmentSeeder`.
 * Matched on `code`, so re-running adds missing items and leaves an edited one alone.
 */
final class UrgentDeliveryItemSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: int, 2: int, 3: int|null}> [name, rate in taka, min urgent lines, max urgent lines (null = no limit)]
     */
    private const array ITEMS = [
        ['Urgent Delivery (1 Test)', 50, 1, 1],
        ['Urgent Delivery (2 Tests)', 100, 2, 2],
        ['Urgent Delivery (3 or More Tests)', 150, 3, null],
    ];

    public function run(): void
    {
        $department = Department::query()->where('code', Department::SERVICE_CHARGES)->first()
            ?? throw new RuntimeException('Department '.Department::SERVICE_CHARGES.' is missing; run DepartmentSeeder first.');

        foreach (self::ITEMS as [$name, $rateInTaka, $minLines, $maxLines]) {
            TestItem::query()->firstOrCreate(['code' => UrgentDeliveryItemAttributes::codeFor($rateInTaka * 100)], [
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

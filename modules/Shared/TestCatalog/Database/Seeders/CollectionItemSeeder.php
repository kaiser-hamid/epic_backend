<?php

namespace Modules\Shared\TestCatalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;
use RuntimeException;

/**
 * The needles and containers a bill adds from its exams (`CollectionItemsResolver`), under Service Charges: the
 * normal needle, the butterfly needle for infants, and the tubes/containers exams are collected in. Never
 * discounted. Rates are demo values until the real price list is in. Needs `DepartmentSeeder`; runs before
 * `TestItemSeeder`, which points its exams at these containers. Matched on `code`, so re-running adds missing
 * items and leaves an edited one alone.
 */
final class CollectionItemSeeder extends Seeder
{
    /**
     * @var array<string, array{0: string, 1: ConsumableRole, 2: int}> code => [name, role, rate in taka]
     */
    public const array ITEMS = [
        'NDL01' => ['Vacuette Needle', ConsumableRole::Needle, 20],
        'NDL02' => ['Butterfly Needle (Child)', ConsumableRole::ChildNeedle, 50],
        'CNT01' => ['Clot Activator Tube (Red)', ConsumableRole::Container, 30],
        'CNT02' => ['EDTA Tube (Purple)', ConsumableRole::Container, 30],
        'CNT03' => ['Sodium Citrate Tube (Blue)', ConsumableRole::Container, 40],
        'CNT04' => ['Lithium Heparin Tube (Green)', ConsumableRole::Container, 40],
        'CNT05' => ['Fluoride Tube (Grey)', ConsumableRole::Container, 30],
        'CNT06' => ['Sterile Container', ConsumableRole::Container, 30],
    ];

    public function run(): void
    {
        $department = Department::query()->where('code', 'SERV')->first()
            ?? throw new RuntimeException('Department SERV is missing; run DepartmentSeeder first.');

        foreach (self::ITEMS as $code => [$name, $role, $rateInTaka]) {
            TestItem::query()->firstOrCreate(['code' => $code], [
                'department_id' => $department->id,
                'department_name' => $department->name,
                'name' => $name,
                'kind' => TestItemKind::Consumable,
                'consumable_role' => $role,
                'discount_group' => null,
                'discount_rate_bp' => 0,
                'discount_not_allowed' => true,
                'rate' => $rateInTaka * 100,
                'is_active' => true,
            ]);
        }
    }
}

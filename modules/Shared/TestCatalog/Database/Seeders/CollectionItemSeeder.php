<?php

namespace Modules\Shared\TestCatalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\ExamCode;
use Modules\Shared\TestCatalog\Services\MasterCode;
use RuntimeException;

/**
 * The needles and containers a bill adds from its exams (`CollectionItemsResolver`), under Service Charges: the
 * normal needle, the butterfly needle for infants, and the tubes/containers exams are collected in. Coded by their
 * role, like the ones added on screen (`C0001` for containers, `MasterCode`; `NDL011` for needles, `ExamCode`). Never
 * discounted. Rates are demo values until the real price list is in. Needs `DepartmentSeeder` and `ReservedExamNumberSeeder`; runs before
 * `TestItemSeeder`, which points its exams at these containers by name. Matched on name, so re-running adds missing
 * items and leaves an edited one alone.
 */
final class CollectionItemSeeder extends Seeder
{
    public const string RED_TUBE = 'Clot Activator Tube (Red)';

    public const string EDTA_TUBE = 'EDTA Tube (Purple)';

    public const string CITRATE_TUBE = 'Sodium Citrate Tube (Blue)';

    public const string HEPARIN_TUBE = 'Lithium Heparin Tube (Green)';

    public const string FLUORIDE_TUBE = 'Fluoride Tube (Grey)';

    public const string STERILE_CONTAINER = 'Sterile Container';

    public const string URINE_CONTAINER = 'Urine Container';

    /**
     * @var list<array{0: string, 1: ConsumableRole, 2: int}> [name, role, rate in taka]
     */
    private const array ITEMS = [
        ['Vacuette Needle', ConsumableRole::Needle, 20],
        ['Butterfly Needle (Child)', ConsumableRole::ChildNeedle, 50],
        [self::RED_TUBE, ConsumableRole::Container, 30],
        [self::EDTA_TUBE, ConsumableRole::Container, 30],
        [self::CITRATE_TUBE, ConsumableRole::Container, 40],
        [self::HEPARIN_TUBE, ConsumableRole::Container, 40],
        [self::FLUORIDE_TUBE, ConsumableRole::Container, 30],
        [self::STERILE_CONTAINER, ConsumableRole::Container, 30],
        [self::URINE_CONTAINER, ConsumableRole::Container, 20],
    ];

    public function run(ExamCode $examCode, MasterCode $masterCode): void
    {
        $department = Department::query()->where('code', Department::SERVICE_CHARGES)->first()
            ?? throw new RuntimeException('Department '.Department::SERVICE_CHARGES.' is missing; run DepartmentSeeder first.');

        foreach (self::ITEMS as [$name, $role, $rateInTaka]) {
            $exists = TestItem::query()->where('kind', TestItemKind::Consumable)->where('name', $name)->exists();

            if ($exists) {
                continue;
            }

            TestItem::query()->create([
                'code' => $role->hasMasterCode() ? $masterCode->nextContainer() : $examCode->nextConsumable($role),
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

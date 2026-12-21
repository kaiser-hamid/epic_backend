<?php

namespace Modules\Shared\TestCatalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\ExamCode;
use RuntimeException;

/**
 * The needles and tubes a bill adds from its exams (`CollectionItemsResolver`), under Service Charges: the adult
 * needle, the child (butterfly) needle for infants, and the tubes exams are collected in. Coded by their type, like
 * the ones added on screen (`CNT001`, `NDL001`, `ExamCode`). Never discounted. Rates are demo values until the real
 * price list is in. Needs `DepartmentSeeder` and `ReservedExamNumberSeeder`; runs before `TestItemSeeder`, which
 * points its exams at these tubes by name. Matched on name, so re-running adds missing items and leaves an edited one
 * alone.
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
     * @var list<array{0: string, 1: ConsumableType, 2: bool, 3: int}> [name, type, child needle, rate in taka]
     */
    private const array ITEMS = [
        ['Vacuette Needle', ConsumableType::Needle, false, 20],
        ['Butterfly Needle (Child)', ConsumableType::Needle, true, 50],
        [self::RED_TUBE, ConsumableType::Tube, false, 30],
        [self::EDTA_TUBE, ConsumableType::Tube, false, 30],
        [self::CITRATE_TUBE, ConsumableType::Tube, false, 40],
        [self::HEPARIN_TUBE, ConsumableType::Tube, false, 40],
        [self::FLUORIDE_TUBE, ConsumableType::Tube, false, 30],
        [self::STERILE_CONTAINER, ConsumableType::Tube, false, 30],
        [self::URINE_CONTAINER, ConsumableType::Tube, false, 20],
    ];

    public function run(ExamCode $examCode): void
    {
        $department = Department::query()->where('code', Department::SERVICE_CHARGES)->first()
            ?? throw new RuntimeException('Department '.Department::SERVICE_CHARGES.' is missing; run DepartmentSeeder first.');

        foreach (self::ITEMS as [$name, $type, $isChild, $rateInTaka]) {
            $exists = TestItem::query()->where('kind', TestItemKind::Consumable)->where('name', $name)->exists();

            if ($exists) {
                continue;
            }

            TestItem::query()->create([
                'code' => $examCode->nextConsumable($type),
                'department_id' => $department->id,
                'department_name' => $department->name,
                'name' => $name,
                'kind' => TestItemKind::Consumable,
                'consumable_type' => $type,
                'is_child' => $isChild,
                'discount_group' => null,
                'discount_rate_bp' => 0,
                'discount_not_allowed' => true,
                'rate' => $rateInTaka * 100,
                'is_active' => true,
            ]);
        }
    }
}

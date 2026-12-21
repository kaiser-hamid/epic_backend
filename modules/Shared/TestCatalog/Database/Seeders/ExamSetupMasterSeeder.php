<?php

namespace Modules\Shared\TestCatalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\TestCatalog\Models\CollectionTime;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Services\MasterCode;

/**
 * The lab setup masters exams point to (Additional Settings): sample types (coded `S0001…` by `MasterCode`), the
 * later collection times of timed tests, and a demo report group per pathology department. Runs before
 * `TestItemSeeder`, which uses them by name. Matched on name, so re-running adds missing rows and leaves edited ones
 * alone.
 */
final class ExamSetupMasterSeeder extends Seeder
{
    public const string BLOOD = 'Blood';

    public const string URINE = 'Urine';

    public const string STOOL = 'Stool';

    public const string SPUTUM = 'Sputum';

    public const string CSF = 'CSF';

    public const string SWAB = 'Swab';

    public const string BODY_FLUID = 'Body Fluid';

    public const string SEMEN = 'Semen';

    public const string TISSUE = 'Tissue';

    public const string ONE_HOUR_GLUCOSE = '1 hr after 75 gm glucose';

    public const string TWO_HOURS_GLUCOSE = '2 hrs after 75 gm glucose';

    public const string TWO_HOURS_BREAKFAST = '2 hrs after breakfast';

    private const array SAMPLE_TYPES = [
        self::BLOOD, self::URINE, self::STOOL, self::SPUTUM, self::CSF, self::SWAB, self::BODY_FLUID, self::SEMEN,
        self::TISSUE,
    ];

    /**
     * @var list<array{0: string, 1: int, 2: int}> [name, minutes after the first draw, sort order]
     */
    private const array COLLECTION_TIMES = [
        [self::ONE_HOUR_GLUCOSE, 60, 10],
        [self::TWO_HOURS_GLUCOSE, 120, 20],
        [self::TWO_HOURS_BREAKFAST, 120, 30],
    ];

    /**
     * @var array<string, array{0: string, 1: int}> department code => [report group name (and header), sort order]
     */
    public const array REPORT_GROUPS = [
        'HAEM' => ['Haematology', 10],
        'BIOC' => ['Biochemistry', 20],
        'HORM' => ['Hormone', 30],
        'IMMU' => ['Immunology', 40],
        'SERO' => ['Serology', 50],
        'CLIN' => ['Clinical Pathology', 60],
    ];

    public function run(MasterCode $masterCode): void
    {
        foreach (self::SAMPLE_TYPES as $name) {
            if (! SampleType::query()->where('name', $name)->exists()) {
                SampleType::query()->create(['code' => $masterCode->nextSampleType(), 'name' => $name, 'is_active' => true]);
            }
        }

        foreach (self::COLLECTION_TIMES as [$name, $minutesAfter, $sortOrder]) {
            CollectionTime::query()->firstOrCreate(['name' => $name], ['minutes_after' => $minutesAfter, 'sort_order' => $sortOrder, 'is_active' => true]);
        }

        foreach (self::REPORT_GROUPS as [$name, $sortOrder]) {
            ReportGroup::query()->firstOrCreate(['name' => $name], [
                'report_header' => mb_strtoupper($name).' REPORT',
                'sort_order' => $sortOrder,
                'is_active' => true,
            ]);
        }
    }
}

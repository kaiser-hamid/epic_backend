<?php

namespace Modules\Shared\TestCatalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\TestCatalog\Enums\DepartmentKind;
use Modules\Shared\TestCatalog\Enums\TestType;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\DepartmentRoom;

/**
 * The departments under each test type (brief §3), and the rooms known so far per branch (printed on the bill's
 * Non-Lab Copy). Histopathology, Immunology, Endoscopy and PFT are not in the brief's list but have demo items, so
 * they stay until the real catalog says otherwise. Blood Bank has two process departments (they open a case) and
 * one charge department (`BB-CHRG`, also inserted by a migration for the additional donor charge). `SERV` holds
 * charges that are not tests, such as the urgent delivery items; it is a charge department, and its items print by
 * their own kind, not by its test type. Branches that do
 * not exist yet are skipped. Matched on `code`, so it is safe to re-run.
 */
final class DepartmentSeeder extends Seeder
{
    /**
     * @var array<string, array{0: string, 1: TestType, 2?: DepartmentKind}> code => [name, test type, kind (default process)]
     */
    private const array DEPARTMENTS = [
        'BIOC' => ['Biochemistry', TestType::Lab],
        'CLIN' => ['Clinical Pathology', TestType::Lab],
        'HAEM' => ['Haematology', TestType::Lab],
        'CYTO' => ['Cyto-Pathology', TestType::Lab],
        'HORM' => ['Hormone', TestType::Lab],
        'MICR' => ['Microbiology', TestType::Lab],
        'MOLB' => ['Molecular Biology', TestType::Lab],
        'SERO' => ['Serology', TestType::Lab],
        'COVID' => ['Covid Lab', TestType::Lab],
        'COVAG' => ['Covid Antigen Lab', TestType::Lab],
        'IMMU' => ['Immunology', TestType::Lab],
        'HIST' => ['Histopathology', TestType::Lab],
        'FNAC' => ['Cyto-Pathology (FNAC)', TestType::Lab],
        'THES' => ['Thesis', TestType::Lab],
        'HONC' => ['Haemato-Oncology', TestType::Lab],
        'OUTS' => ['Outsourcing', TestType::Outsourcing],
        'RAD' => ['Radiology', TestType::Imaging],
        'MRI' => ['MRI', TestType::Imaging],
        'AUDIO' => ['Audiometry', TestType::Imaging],
        'OPG' => ['OPG', TestType::Imaging],
        'XRAY' => ['X-Ray', TestType::Imaging],
        'DXRAY' => ['Dental X-Ray', TestType::Imaging],
        'CBCT' => ['CBCT', TestType::Imaging],
        'USG' => ['USG', TestType::Imaging],
        'CT' => ['CT Scan', TestType::Imaging],
        'ECG' => ['ECG', TestType::Imaging],
        'EEG' => ['EEG', TestType::Imaging],
        'ECHO' => ['Echo', TestType::Imaging],
        'ENDO' => ['Endoscopy', TestType::Imaging],
        'PFT' => ['Pulmonary Function Test', TestType::Imaging],
        'NEURO' => ['Neuro Diagnosis', TestType::Imaging],
        'NUCM' => ['Nuclear Medicine', TestType::Imaging],
        'OPHT' => ['Ophthalmology', TestType::Imaging],
        'BB-COMP' => ['Blood Component', TestType::BloodBank],
        'BB-SERV' => ['Blood Bank Service', TestType::BloodBank],
        'BB-CHRG' => ['Blood Bank Charge', TestType::BloodBank, DepartmentKind::Charge],
        'SERV' => ['Service Charges', TestType::Lab, DepartmentKind::Charge],
    ];

    /**
     * @var array<string, array<string, string>> branch code => [department code => room no]
     */
    private const array ROOMS = [
        'NE' => ['BB-COMP' => '900', 'BB-SERV' => '900', 'BB-CHRG' => '900'],
    ];

    public function run(): void
    {
        foreach (self::DEPARTMENTS as $code => $department) {
            Department::query()->updateOrCreate(['code' => $code], [
                'name' => $department[0],
                'test_type' => $department[1],
                'kind' => $department[2] ?? DepartmentKind::Process,
                'is_active' => true,
            ]);
        }

        foreach (self::ROOMS as $branchCode => $rooms) {
            $branch = Branch::query()->where('code', $branchCode)->first();

            if ($branch === null) {
                continue;
            }

            foreach ($rooms as $departmentCode => $roomNo) {
                DepartmentRoom::query()->updateOrCreate([
                    'branch_id' => $branch->id,
                    'department_id' => Department::query()->where('code', $departmentCode)->value('id'),
                ], ['room_no' => $roomNo]);
            }
        }
    }
}

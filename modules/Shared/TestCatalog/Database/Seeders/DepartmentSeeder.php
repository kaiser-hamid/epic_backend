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
 * their own kind, not by its test type. The numbering code (two letters) starts each department's test item codes
 * (`BC001`). Branches that do not exist yet are skipped. Matched on `code`, so it is safe to re-run.
 */
final class DepartmentSeeder extends Seeder
{
    /**
     * @var array<string, array{0: string, 1: string, 2: TestType, 3?: DepartmentKind}> code => [name, numbering code, test type, kind (default process)]
     */
    private const array DEPARTMENTS = [
        'BIOC' => ['Biochemistry', 'BC', TestType::Lab],
        'CLIN' => ['Clinical Pathology', 'CP', TestType::Lab],
        'HAEM' => ['Haematology', 'HM', TestType::Lab],
        'CYTO' => ['Cyto-Pathology', 'CY', TestType::Lab],
        'HORM' => ['Hormone', 'HR', TestType::Lab],
        'MICR' => ['Microbiology', 'MB', TestType::Lab],
        'MOLB' => ['Molecular Biology', 'ML', TestType::Lab],
        'SERO' => ['Serology', 'SR', TestType::Lab],
        'COVID' => ['Covid Lab', 'CV', TestType::Lab],
        'COVAG' => ['Covid Antigen Lab', 'CA', TestType::Lab],
        'IMMU' => ['Immunology', 'IM', TestType::Lab],
        'HIST' => ['Histopathology', 'HS', TestType::Lab],
        'FNAC' => ['Cyto-Pathology (FNAC)', 'FN', TestType::Lab],
        'THES' => ['Thesis', 'TH', TestType::Lab],
        'HONC' => ['Haemato-Oncology', 'HO', TestType::Lab],
        'OUTS' => ['Outsourcing', 'OS', TestType::Outsourcing],
        'RAD' => ['Radiology', 'RD', TestType::Imaging],
        'MRI' => ['MRI', 'MR', TestType::Imaging],
        'AUDIO' => ['Audiometry', 'AU', TestType::Imaging],
        'OPG' => ['OPG', 'OP', TestType::Imaging],
        'XRAY' => ['X-Ray', 'XR', TestType::Imaging],
        'DXRAY' => ['Dental X-Ray', 'DX', TestType::Imaging],
        'CBCT' => ['CBCT', 'CB', TestType::Imaging],
        'USG' => ['USG', 'US', TestType::Imaging],
        'CT' => ['CT Scan', 'CT', TestType::Imaging],
        'ECG' => ['ECG', 'EC', TestType::Imaging],
        'EEG' => ['EEG', 'EE', TestType::Imaging],
        'ECHO' => ['Echo', 'EH', TestType::Imaging],
        'ENDO' => ['Endoscopy', 'EN', TestType::Imaging],
        'PFT' => ['Pulmonary Function Test', 'PF', TestType::Imaging],
        'NEURO' => ['Neuro Diagnosis', 'NR', TestType::Imaging],
        'NUCM' => ['Nuclear Medicine', 'NM', TestType::Imaging],
        'OPHT' => ['Ophthalmology', 'OT', TestType::Imaging],
        'BB-COMP' => ['Blood Component', 'BP', TestType::BloodBank],
        'BB-SERV' => ['Blood Bank Service', 'BS', TestType::BloodBank],
        'BB-CHRG' => ['Blood Bank Charge', 'BH', TestType::BloodBank, DepartmentKind::Charge],
        'SERV' => ['Service Charges', 'SC', TestType::Lab, DepartmentKind::Charge],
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
                'numbering_code' => $department[1],
                'test_type' => $department[2],
                'kind' => $department[3] ?? DepartmentKind::Process,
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

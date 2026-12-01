<?php

namespace Modules\Shared\Doctor\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\Doctor\Models\DoctorDepartment;

/**
 * The departments referring doctors belong to, as listed in `docs/departments/dr-departments.csv`. The numbering
 * code is the two letters inside a doctor code (`DMD00001`). Matched on `code`, so it is safe to re-run.
 */
final class DoctorDepartmentSeeder extends Seeder
{
    /**
     * @var array<string, array{0: string, 1: string}> code => [title, numbering code]
     */
    private const array DEPARTMENTS = [
        'MED' => ['Medicine', 'MD'],
        'CARD' => ['Cardiology', 'CD'],
        'NMED' => ['Neuromedicine', 'NM'],
        'NSUR' => ['Neurosurgery', 'NS'],
        'GAST' => ['Gastroenterology', 'GE'],
        'HEPA' => ['Hepatology', 'HP'],
        'ENDO' => ['Endocrinology', 'ED'],
        'NEPH' => ['Nephrology', 'NP'],
        'RHEU' => ['Rheumatology', 'RH'],
        'RESP' => ['Respiratory Medicine', 'RM'],
        'HEMA' => ['Hematology', 'HM'],
        'ONCO' => ['Oncology', 'ON'],
        'SURG' => ['General Surgery', 'SG'],
        'HBSR' => ['Hepatobiliary Surgery', 'HB'],
        'CTSR' => ['Cardiovascular & Thoracic Surgery', 'CT'],
        'ORTH' => ['Orthopedics', 'OR'],
        'UROL' => ['Urology', 'UR'],
        'GYNO' => ['Gynecology & Obstetrics', 'GO'],
        'ENT' => ['ENT', 'EN'],
        'DERM' => ['Dermatology & Venereology', 'DM'],
        'PSYC' => ['Psychiatry', 'PY'],
        'PHYM' => ['Physical Medicine', 'PM'],
        'PAED' => ['Pediatrics', 'PD'],
        'PSUR' => ['Pediatric Surgery', 'PS'],
        'PCAR' => ['Pediatric Cardiology', 'PC'],
        'PNEP' => ['Pediatric Nephrology', 'PN'],
        'PNEU' => ['Pediatric Neurology', 'PR'],
        'PGAS' => ['Pediatric Gastroenterology & Nutrition', 'PG'],
        'NUTR' => ['Nutrition', 'NT'],
        'GENP' => ['General Physician', 'GP'],
    ];

    public function run(): void
    {
        foreach (self::DEPARTMENTS as $code => [$title, $numberingCode]) {
            DoctorDepartment::query()->updateOrCreate(['code' => $code], [
                'title' => $title,
                'numbering_code' => $numberingCode,
                'is_active' => true,
            ]);
        }
    }
}

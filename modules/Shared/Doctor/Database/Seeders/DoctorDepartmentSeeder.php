<?php

namespace Modules\Shared\Doctor\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\Doctor\Models\DoctorDepartment;

/**
 * The departments referring doctors belong to. The numbering code is the two letters inside a doctor code
 * (`DMD00001`). Matched on `code`, so it is safe to re-run.
 */
final class DoctorDepartmentSeeder extends Seeder
{
    /**
     * @var array<string, array{0: string, 1: string}> code => [title, numbering code]
     */
    private const array DEPARTMENTS = [
        'MED' => ['Medicine', 'MD'],
        'CARD' => ['Cardiology', 'CD'],
        'SURG' => ['Surgery', 'SG'],
        'GYNO' => ['Gynae & Obs', 'GO'],
        'PAED' => ['Paediatrics', 'PD'],
        'ORTH' => ['Orthopaedics', 'OR'],
        'NEUR' => ['Neurology', 'NR'],
        'NEPH' => ['Nephrology', 'NP'],
        'GAST' => ['Gastroenterology', 'GE'],
        'HEPA' => ['Hepatology', 'HP'],
        'ENDO' => ['Endocrinology', 'ED'],
        'CHST' => ['Chest & Respiratory Medicine', 'CH'],
        'ONCO' => ['Oncology', 'ON'],
        'UROL' => ['Urology', 'UR'],
        'ENT' => ['ENT', 'EN'],
        'OPHT' => ['Ophthalmology', 'OP'],
        'DERM' => ['Dermatology', 'DM'],
        'PSYC' => ['Psychiatry', 'PS'],
        'RHEU' => ['Rheumatology', 'RH'],
        'DENT' => ['Dental', 'DN'],
        'RADI' => ['Radiology', 'RD'],
        'PATH' => ['Pathology', 'PT'],
        'GENP' => ['General Practice', 'GP'],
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

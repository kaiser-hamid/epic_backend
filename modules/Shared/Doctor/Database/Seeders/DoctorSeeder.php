<?php

namespace Modules\Shared\Doctor\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Doctor\Models\DoctorDepartment;
use Modules\Shared\Doctor\Services\DoctorCode;

/**
 * 500 demo referring doctors spread over the doctor departments, about 1 in 20 inactive. Codes come from
 * `DoctorCode`, so each department's counter continues after them. Needs the departments
 * (`DoctorDepartmentSeeder`); skipped when doctors exist. They are not sent to the search index one by one; run
 * `php artisan scout:import "Modules\Shared\Doctor\Models\Doctor"` after seeding.
 */
final class DoctorSeeder extends Seeder
{
    private const COUNT = 500;

    public function run(DoctorCode $doctorCode): void
    {
        $departments = DoctorDepartment::query()->active()->get();

        if ($departments->isEmpty() || Doctor::query()->exists()) {
            return;
        }

        $degrees = ['MBBS', 'MBBS, FCPS (Medicine)', 'MBBS, MD (Cardiology)', 'MBBS, MS (Surgery)', 'MBBS, FCPS (Gynae & Obs)', 'MBBS, DCH', 'MBBS, FRCS'];
        $creatorId = User::query()->orderBy('id')->value('id');

        Doctor::withoutSyncingToSearch(function () use ($departments, $degrees, $creatorId, $doctorCode): void {
            for ($index = 0; $index < self::COUNT; $index++) {
                $department = $departments->random();

                Doctor::factory()->create([
                    'code' => $doctorCode->next($department),
                    'department_id' => $department->id,
                    'degree' => fake()->randomElement($degrees),
                    'is_active' => fake()->boolean(95),
                    'created_by' => $creatorId,
                ]);
            }
        });
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\BloodBank\Database\Seeders\BillableItemSeeder;
use Modules\BloodBank\Database\Seeders\ComponentTypeSeeder;
use Modules\BloodBank\Database\Seeders\StorageLocationSeeder;
use Modules\Shared\Auth\Database\Seeders\UserSeeder;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Database\Seeders\DiscountPolicySeeder;
use Modules\Shared\Billing\Database\Seeders\DiscountReferenceSeeder;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Branch\Models\BranchModule;
use Modules\Shared\Doctor\Database\Seeders\DoctorDepartmentSeeder;
use Modules\Shared\Doctor\Database\Seeders\DoctorSeeder;
use Modules\Shared\Printing\Database\Seeders\BarcodeLabelSeeder;
use Modules\Shared\Rbac\Actions\SeedRoleTemplates;
use Modules\Shared\Rbac\Actions\SyncPermissionCatalog;
use Modules\Shared\TestCatalog\Database\Seeders\BloodBankTestItemSeeder;
use Modules\Shared\TestCatalog\Database\Seeders\CollectionItemSeeder;
use Modules\Shared\TestCatalog\Database\Seeders\DepartmentSeeder;
use Modules\Shared\TestCatalog\Database\Seeders\ExamSetupMasterSeeder;
use Modules\Shared\TestCatalog\Database\Seeders\ReservedExamNumberSeeder;
use Modules\Shared\TestCatalog\Database\Seeders\TestItemSeeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(SyncPermissionCatalog $syncPermissionCatalog, SeedRoleTemplates $seedRoleTemplates, Application $app): void
    {
        $syncPermissionCatalog->handle();
        $seedRoleTemplates->handle();

        // The branch code is also the prefix of its invoice numbers (e.g. NE2611120001).
        // Optional modules per branch: only East Gate runs a blood bank and the lab (Pathology) on this system for now.
        // The lab room (Pathology sample collection zone) is kept per branch; the Lab Copy prints no room.
        $branches = [
            'NE' => ['East Gate', ['blood-bank', 'lab'], '201'],
            'NM' => ['Medical Main Gate', [], '301'],
            'NA' => ['Anderkilla', [], null],
            'NH' => ['Halishahar', [], null],
            'NG' => ['Golden Core', [], null],
        ];

        foreach ($branches as $code => [$name, $modules, $labRoomNo]) {
            $branch = Branch::query()->firstOrCreate(['code' => $code], ['name' => $name, 'lab_room_no' => $labRoomNo, 'is_active' => true]);

            foreach ($modules as $module) {
                BranchModule::query()->firstOrCreate(['branch_id' => $branch->id, 'module' => $module]);
            }
        }

        $this->call([DiscountPolicySeeder::class, DepartmentSeeder::class, DoctorDepartmentSeeder::class, CollectionItemSeeder::class, ReservedExamNumberSeeder::class, ExamSetupMasterSeeder::class, TestItemSeeder::class, BloodBankTestItemSeeder::class, ComponentTypeSeeder::class, BillableItemSeeder::class, BarcodeLabelSeeder::class]);

        User::factory()->superAdmin()->mustChangePassword()->create([
            'employee_id' => 'EMP-0001',
            'name' => 'Test User',
            'username' => 'khtusher',
            'password' => Hash::make('321321'),
            'must_change_password' => false,
        ]);

        $this->call(StorageLocationSeeder::class);

        // Demo staff (password `password`), made-up doctors and sample discount lists never reach production.
        // After the super admin: staff numbers continue from EMP-0002, and doctors are created by the first user.
        if (! $app->isProduction()) {
            $this->call([UserSeeder::class, DoctorSeeder::class, DiscountReferenceSeeder::class]);
        }
    }
}

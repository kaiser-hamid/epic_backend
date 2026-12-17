<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A Corp. Pre-health Entry bill names the employee it checked up (`corporate_employee_id`), their company
 * (`corporate_id`, its name kept as it was then in `corporate_name`, shown on the bill page and the Customer Copy) and
 * the exam group billed (`corporate_checkup_group_id`). All null on every other bill.
 *
 * One checkup per employee: at most one live (active, not deleted) bill per employee. A cancelled bill frees them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sh_billing', function (Blueprint $table) {
            $table->foreignId('corporate_employee_id')->nullable()->after('health_package_name')->constrained('sh_corporate_employees');
            $table->foreignId('corporate_id')->nullable()->after('corporate_employee_id')->constrained('sh_corporates');
            $table->string('corporate_name', 150)->nullable()->after('corporate_id');
            $table->foreignId('corporate_checkup_group_id')->nullable()->after('corporate_name')->constrained('sh_corporate_checkup_groups');
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX sh_billing_corporate_employee_live_unique
            ON sh_billing (corporate_employee_id)
            WHERE corporate_employee_id IS NOT NULL AND status = 'active' AND deleted_at IS NULL
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS sh_billing_corporate_employee_live_unique');

        Schema::table('sh_billing', function (Blueprint $table) {
            $table->dropConstrainedForeignId('corporate_checkup_group_id');
            $table->dropColumn('corporate_name');
            $table->dropConstrainedForeignId('corporate_id');
            $table->dropConstrainedForeignId('corporate_employee_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Health Package Entry bill names the package it sold (`health_package_id`) and keeps its name as it was then
 * (`health_package_name`), shown on the bill page and the Customer Copy even if the package is renamed later. Both
 * are null on every other bill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sh_billing', function (Blueprint $table) {
            $table->foreignId('health_package_id')->nullable()->after('patient_type')->constrained('sh_health_packages');
            $table->string('health_package_name', 150)->nullable()->after('health_package_id');
        });
    }

    public function down(): void
    {
        Schema::table('sh_billing', function (Blueprint $table) {
            $table->dropConstrainedForeignId('health_package_id');
            $table->dropColumn('health_package_name');
        });
    }
};

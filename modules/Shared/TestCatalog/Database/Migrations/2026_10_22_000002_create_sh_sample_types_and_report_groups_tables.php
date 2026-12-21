<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The lab setup masters an exam points to (Diagnostic System > Configuration):
 *
 * - `sh_sample_types`: the specimen collected (Blood, Urine, Stool…). `code` is `S` + four digits (`S0001`,
 *   `MasterCode`). Exams of one department and tube share it only when their sample type is the same too.
 * - `sh_report_groups`: exams of one bill in the same group print on one report page, under its `report_header`
 *   ("BIOCHEMISTRY REPORT").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_sample_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 5)->unique();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('sh_report_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('report_header')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_report_groups');
        Schema::dropIfExists('sh_sample_types');
    }
};

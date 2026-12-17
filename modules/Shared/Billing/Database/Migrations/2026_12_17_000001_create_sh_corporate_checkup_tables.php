<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corporate pre-health checkups, kept by the marketing team (Marketing > Corporate Checkups) for every branch, under a
 * corporate whose scope offers the checkup (`sh_corporates.scope`):
 *
 * - `sh_corporate_checkup_groups`: a company's exam groups, each composed like a health package: a fixed price
 *   (`package_price`, paisa: what a checkup bill charges, all left due for the company) over a fixed set of exams plus
 *   the needles and containers they need (`sh_corporate_checkup_group_items`, worked out with Add Vacuette when the
 *   group is saved), billed `delivery_hours` after billing. The rates are the catalog's at billing. Names are unique
 *   within the company. Deactivated, never deleted.
 * - `sh_corporate_employees`: the company's employees, each with the exam group they get. `employee_code` is the
 *   company's own employee ID (unique within the company, deleted rows included). `date_of_birth` is always kept: as
 *   given, or back-calculated from the typed age (`age_years`, kept as typed; `PatientAge`). `patient_id` is the
 *   patient their first checkup bill registered, reused by a later bill (after a cancel) until their details change.
 *   An employee with a live checkup bill is locked. One never billed may be deleted (soft).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_corporate_checkup_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corporate_id')->constrained('sh_corporates');
            $table->string('name', 150);
            $table->unsignedBigInteger('package_price');
            $table->unsignedSmallInteger('delivery_hours');
            $table->boolean('is_active')->default(true);
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(['corporate_id', 'name']);
        });

        Schema::create('sh_corporate_checkup_group_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corporate_checkup_group_id')->constrained('sh_corporate_checkup_groups');
            $table->foreignId('test_item_id')->constrained('sh_test_items');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedSmallInteger('position');
            $table->timestampsTz();

            $table->unique(['corporate_checkup_group_id', 'test_item_id']);
        });

        Schema::create('sh_corporate_employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('corporate_id')->constrained('sh_corporates');
            $table->foreignId('corporate_checkup_group_id')->constrained('sh_corporate_checkup_groups');
            $table->string('employee_code', 50);
            $table->string('name');
            $table->string('phone', 20);
            $table->string('gender', 10);
            $table->unsignedSmallInteger('age_years')->nullable();
            $table->date('date_of_birth');
            $table->string('designation', 150);
            $table->string('blood_group', 10)->nullable();
            $table->string('national_id', 30)->nullable();
            $table->foreignId('patient_id')->nullable()->constrained('sh_patient_master');
            $table->boolean('is_active')->default(true);
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(['corporate_id', 'employee_code']);
            $table->index(['corporate_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_corporate_employees');
        Schema::dropIfExists('sh_corporate_checkup_group_items');
        Schema::dropIfExists('sh_corporate_checkup_groups');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A bill's lab order (opened with the bill), its tubes (one LAB No each), its report pages and its tests: one row per
 * billed exam, or per sample collection of a panel, saying which tube it is collected in and which page it prints on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lab_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_id')->unique()->constrained('sh_billing');
            $table->foreignId('branch_id')->constrained('sh_branches');
            $table->foreignId('patient_master_id')->constrained('sh_patient_master');
            $table->string('status')->index();
            $table->foreignId('created_by')->constrained('users');
            $table->timestampsTz();
        });

        Schema::create('lab_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_order_id')->constrained('lab_orders');
            $table->string('lab_no', 11)->unique();
            $table->foreignId('department_id')->constrained('sh_departments');
            $table->foreignId('sample_type_id')->nullable()->constrained('sh_sample_types');
            // Null: no tube, the patient brought the sample and its LAB No label is stuck on it.
            $table->foreignId('tube_item_id')->nullable()->constrained('sh_test_items');
            // The collection sequence (1 = the first draw).
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->boolean('own_tube')->default(false);
            $table->foreignId('split_from_id')->nullable()->constrained('lab_samples');
            $table->string('status');
            $table->timestampTz('collected_at')->nullable();
            $table->foreignId('collected_by')->nullable()->constrained('users');
            // The Collect form that collected it: a resubmitted form gets its tubes back, another is refused.
            $table->uuid('collection_key')->nullable();
            $table->timestampsTz();

            $table->index(['lab_order_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('lab_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_order_id')->constrained('lab_orders');
            $table->foreignId('report_group_id')->nullable()->constrained('sh_report_groups');
            $table->string('report_header', 150)->nullable();
            $table->unsignedSmallInteger('position');
            $table->string('status');
            $table->timestampsTz();

            $table->unique(['lab_order_id', 'position']);
        });

        Schema::create('lab_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_order_id')->constrained('lab_orders');
            $table->foreignId('billing_item_id')->index()->constrained('sh_billing_items');
            $table->foreignId('test_item_id')->constrained('sh_test_items');
            $table->foreignId('part_item_id')->constrained('sh_test_items');
            $table->foreignId('lab_sample_id')->index()->constrained('lab_samples');
            $table->foreignId('lab_report_id')->nullable()->index()->constrained('lab_reports');
            $table->string('status');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_tests');
        Schema::dropIfExists('lab_reports');
        Schema::dropIfExists('lab_samples');
        Schema::dropIfExists('lab_orders');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Health packages, kept by the marketing team (Marketing > Health Packages) for every branch: a fixed selling price
 * (`package_price`, paisa: what a package bill's patient pays) over a fixed set of exams plus the needles and containers
 * they need (`sh_health_package_items`, worked out with Add Vacuette when the package is saved). The items' rates are
 * not stored: a package's total and discount always follow the catalog, only its price is fixed. `gender` is who it is
 * for (`male`, `female`, `both`). `delivery_hours` times a package bill's exams. Only an active package is offered on a bill; packages are deactivated, never deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_health_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('gender', 10);
            $table->unsignedBigInteger('package_price');
            $table->unsignedSmallInteger('delivery_hours');
            $table->boolean('is_active')->default(true);
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        Schema::create('sh_health_package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('health_package_id')->constrained('sh_health_packages');
            $table->foreignId('test_item_id')->constrained('sh_test_items');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedSmallInteger('position');
            $table->timestampsTz();

            $table->unique(['health_package_id', 'test_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_health_package_items');
        Schema::dropIfExists('sh_health_packages');
    }
};

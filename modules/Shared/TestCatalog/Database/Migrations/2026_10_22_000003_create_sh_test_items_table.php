<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The bottom of the catalog: Test Type › Department › Test Item; an item's test type is its department's.
 *
 * - `discount_group` (`DiscountGroup`): the discount table column the item is discounted under; null means no
 *   discount policy ever discounts it.
 * - `discount_rate_bp`: the item's own rate, overriding the policy's, in basis points (1000 = 10 %, 0 = never
 *   discounted); null follows the policy.
 * - `kind` (`TestItemKind`): exam, consumable, urgent delivery item or other service.
 * - `normal_delivery_hours` / `urgent_delivery_hours`: an exam's report is ready this many hours after billing; an
 *   urgent line uses the urgent hours (the normal ones when it has none). Null normal hours = no delivery time.
 * - `gender` (`Gender`): the exam is only for this gender; null = any.
 * - `urgent_min_lines` / `urgent_max_lines`: how many urgent exam lines an urgent delivery item allows (null max =
 *   no upper limit). Only urgent delivery items have them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_test_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained('sh_departments');
            $table->string('code')->unique();
            $table->string('name')->index();
            $table->string('short_name', 50)->nullable();
            $table->string('kind')->default('exam')->index();
            $table->string('department_name')->comment('Redundant data for query optimization');
            $table->string('discount_group')->nullable();
            $table->unsignedBigInteger('rate')->default(0);
            $table->unsignedSmallInteger('discount_rate_bp')->nullable();
            $table->unsignedSmallInteger('normal_delivery_hours')->nullable();
            $table->unsignedSmallInteger('urgent_delivery_hours')->nullable();
            $table->string('gender')->nullable();
            $table->unsignedSmallInteger('urgent_min_lines')->nullable();
            $table->unsignedSmallInteger('urgent_max_lines')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_test_items');
    }
};

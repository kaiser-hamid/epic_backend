<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The bottom of the catalog: Test Type › Department › Test Item; an item's test type is its department's.
 *
 * - `discount_group` (`DiscountGroup`): the discount table column the item is discounted under; null means no
 *   discount policy ever discounts it.
 * - `discount_not_allowed`: the item is never discounted (no policy rate, custom discount, approval share or
 *   rounding cut-off). Kept in step with `discount_rate_bp` = 0 (check constraint).
 * - `discount_rate_bp`: the item's own rate, overriding the policy's, in basis points (1000 = 10 %); 0 exactly when
 *   `discount_not_allowed`; null follows the policy.
 * - `kind` (`TestItemKind`): exam, consumable, urgent delivery item or other service.
 * - `normal_delivery_hours` / `urgent_delivery_hours`: an exam's report is ready this many hours after billing; an
 *   urgent line uses the urgent hours (the normal ones when it has none). Null normal hours = no delivery time.
 * - `gender` (`Gender`): the exam is only for this gender; null = any.
 * - `urgent_min_lines` / `urgent_max_lines`: how many urgent exam lines an urgent delivery item allows (null max =
 *   no upper limit). Only urgent delivery items have them.
 * - `old_rate`: the previous rate in paisa, for reference only; never priced. `vat_rate_bp`: VAT in basis points,
 *   stored only; bills don't apply VAT yet.
 * - Collection, exams only (they decide the needles and tubes a bill adds, see `CollectionItemsResolver`):
 *   `container_item_id` the tube/container item (a `consumable` with role `container`; null = none), shared on a
 *   bill by the exams of the same department and container unless `collect_individually`; `needle`
 *   (`NeedleRequirement`: none, one shared per bill, or separate); `collection_count` how many times the sample is
 *   drawn (2 for a timed test), each extra draw taking its own needle and container.
 * - `consumable_role` (`ConsumableRole`), consumables only: container, needle or child needle. At most one active
 *   item per needle role.
 * - `code`: the department's numbering code + three digits (`BC001`), generated unless a reserved number
 *   (`sh_reserve_exam_codes`) is picked. Items added by seeders and migrations may keep older codes (`BB-ADDL-DONOR`).
 * - `idempotency_key`: the Add exam form that created the item; a resubmitted form finds it instead of adding another.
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
            $table->unsignedBigInteger('old_rate')->nullable();
            $table->unsignedSmallInteger('vat_rate_bp')->nullable();
            $table->unsignedSmallInteger('discount_rate_bp')->nullable();
            $table->boolean('discount_not_allowed')->default(false);
            $table->unsignedSmallInteger('normal_delivery_hours')->nullable();
            $table->unsignedSmallInteger('urgent_delivery_hours')->nullable();
            $table->string('gender')->nullable();
            $table->unsignedSmallInteger('urgent_min_lines')->nullable();
            $table->unsignedSmallInteger('urgent_max_lines')->nullable();
            $table->foreignId('container_item_id')->nullable()->constrained('sh_test_items');
            $table->boolean('collect_individually')->default(false);
            $table->string('needle')->default('none');
            $table->unsignedSmallInteger('collection_count')->default(1);
            $table->string('consumable_role')->nullable();
            $table->boolean('is_active')->default(true);
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        DB::statement(<<<'SQL'
            alter table sh_test_items add constraint sh_test_items_discount_not_allowed_check
            check (discount_not_allowed = coalesce(discount_rate_bp = 0, false))
            SQL);

        DB::statement(<<<'SQL'
            create unique index sh_test_items_needle_role_unique on sh_test_items (consumable_role)
            where consumable_role in ('needle', 'child_needle') and is_active and deleted_at is null
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_test_items');
    }
};

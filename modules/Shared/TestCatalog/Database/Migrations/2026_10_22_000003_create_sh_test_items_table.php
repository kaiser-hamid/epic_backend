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
 * - Collection, exams only (Additional Settings; they decide the needles and tubes a bill adds and the samples Lab
 *   labels, see `CollectionPlanner`): its tubes and needles are its service items (`sh_test_item_service_items`);
 *   `sample_type_id` the specimen; `collect_individually` (legacy Collect Vacutainer Individually) gives it its own
 *   tube instead of sharing one with the bill's exams of the same sequence, department, tube and sample type;
 *   `collect_needle_individually` its own needle instead of the one shared per sequence; `collection_times` (legacy
 *   Number of Collection Time, 1 to 9) how many times it is drawn, the highest sequence (SCN) its sample collections
 *   may use; null: nothing is collected, so it adds no tube or needle to a bill and Lab leaves it out. An exam with sample collections (`sh_test_item_collections`: a panel such as GTT, or an exam drawn
 *   later that lists itself with its sequence) is collected as those instead. `min_collection_volume` and
 *   `collection_instructions` are shown to the phlebotomist.
 * - Report, exams only: `report_type` (`ReportType`: own page, a group's shared page, or none) and `report_group_id`
 *   (set exactly for `group`, check constraint).
 * - `consumable_type` (`ConsumableType`), consumables only: tube or needle; `is_child` marks the child (butterfly)
 *   needle, used for patients under 1 year. Several needles may be active; each exam lists its own.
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
            $table->foreignId('sample_type_id')->nullable()->constrained('sh_sample_types');
            $table->boolean('collect_individually')->default(false);
            $table->boolean('collect_needle_individually')->default(false);
            $table->unsignedSmallInteger('collection_times')->nullable()->default(1);
            $table->string('min_collection_volume', 50)->nullable();
            $table->text('collection_instructions')->nullable();
            $table->string('report_type')->default('single');
            $table->foreignId('report_group_id')->nullable()->constrained('sh_report_groups');
            $table->string('consumable_type')->nullable();
            $table->boolean('is_child')->default(false);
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
            alter table sh_test_items add constraint sh_test_items_report_group_check
            check ((report_group_id is not null) = (report_type = 'group'))
            SQL);

        DB::statement(<<<'SQL'
            alter table sh_test_items add constraint sh_test_items_collection_times_check
            check (collection_times between 1 and 9)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_test_items');
    }
};

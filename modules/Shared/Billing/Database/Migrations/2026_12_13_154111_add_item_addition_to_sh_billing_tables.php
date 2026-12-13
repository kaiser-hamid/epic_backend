<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Post Order Exam Add (plan §2.7).
 *
 * - `sh_billing_items.added_in_change_id`: the Exam Add change that put the line on the bill (null for the bill's own
 *   lines). The unique (`billing_id`, `test_item_id`) covers active tests and services only, so a cancelled exam can
 *   be added again and an add brings its own needle and tube lines.
 * - `sh_billing_changes` approval columns: an Exam Add on a bill whose discount policy needs approval waits for the
 *   in-charge's decision on the new lines' discount (`approval_status` pending, the `requested_discount_amount`), then
 *   keeps the `approved_discount_amount` (0 when rejected), who decided, when and the remark. Null on other changes.
 * - `sh_billing_payments.billing_change_id`: the change a payment was taken with (the cash paid on an Exam Add).
 */
return new class extends Migration
{
    private const string ACTIVE_TEST_INDEX = 'sh_billing_items_active_test_unique';

    public function up(): void
    {
        Schema::table('sh_billing_changes', function (Blueprint $table) {
            $table->string('approval_status')->nullable()->after('details')->index();
            $table->unsignedBigInteger('requested_discount_amount')->nullable()->after('approval_status');
            $table->unsignedBigInteger('approved_discount_amount')->nullable()->after('requested_discount_amount');
            $table->foreignId('decided_by')->nullable()->after('approved_discount_amount')->constrained('users');
            $table->timestampTz('decided_at')->nullable()->after('decided_by');
            $table->string('decision_remark', 500)->nullable()->after('decided_at');
        });

        Schema::table('sh_billing_items', function (Blueprint $table) {
            $table->foreignId('added_in_change_id')->nullable()->after('cancellation_reason')->constrained('sh_billing_changes');
            $table->dropUnique(['billing_id', 'test_item_id']);
        });

        DB::statement('CREATE UNIQUE INDEX '.self::ACTIVE_TEST_INDEX." ON sh_billing_items (billing_id, test_item_id) WHERE status = 'active' AND item_kind <> 'consumable'");

        Schema::table('sh_billing_payments', function (Blueprint $table) {
            $table->foreignId('billing_change_id')->nullable()->after('remarks')->constrained('sh_billing_changes');
        });
    }

    public function down(): void
    {
        Schema::table('sh_billing_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('billing_change_id');
        });

        DB::statement('DROP INDEX '.self::ACTIVE_TEST_INDEX);

        Schema::table('sh_billing_items', function (Blueprint $table) {
            $table->unique(['billing_id', 'test_item_id']);
            $table->dropConstrainedForeignId('added_in_change_id');
        });

        Schema::table('sh_billing_changes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['approval_status', 'requested_discount_amount', 'approved_discount_amount', 'decided_at', 'decision_remark']);
        });
    }
};

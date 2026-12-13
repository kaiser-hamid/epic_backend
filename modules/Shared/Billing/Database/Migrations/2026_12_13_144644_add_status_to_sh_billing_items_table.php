<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Post Order Exam Cancel (plan §2.5).
 *
 * - A bill line is `active` or `cancelled` (`BillingItemStatus`); a cancelled line keeps who cancelled it, when and
 *   why, and is never deleted. The bill's totals cover its active lines only.
 * - A cancel may lower the payable below what was paid (the rest is refund due), so `paid_amount <= amount` gives way
 *   to `paid_amount >= 0`. `online_payable_amount <= amount` stays: an exam cancel lowers the link amount with the
 *   payable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sh_billing_items', function (Blueprint $table) {
            $table->string('status')->default('active')->after('net_amount');
            $table->timestampTz('cancelled_at')->nullable()->after('status');
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users');
            $table->string('cancellation_reason', 500)->nullable()->after('cancelled_by');
        });

        DB::statement('ALTER TABLE sh_billing DROP CONSTRAINT sh_billing_paid_amount_check');
        DB::statement('ALTER TABLE sh_billing ADD CONSTRAINT sh_billing_paid_amount_check CHECK (paid_amount >= 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE sh_billing DROP CONSTRAINT sh_billing_paid_amount_check');
        DB::statement('ALTER TABLE sh_billing ADD CONSTRAINT sh_billing_paid_amount_check CHECK (paid_amount <= amount)');

        Schema::table('sh_billing_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['status', 'cancelled_at', 'cancellation_reason']);
        });
    }
};

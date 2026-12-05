<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bills record when the reports will be delivered and how they are paid.
 *
 * - `paid_amount`: integer paisa received so far (at the counter, or reported by the payment gateway), never
 *   more than the payable `amount`. The due is `amount` − `paid_amount`.
 * - `online_payable_amount`: on an online bill, what its payment link charges (the paid amount the cashier typed,
 *   at most `amount`); the rest is a due or a discount waiting for approval. Null on cash bills.
 * - `payment_method` (`PaymentMethod`): Cash or Online. `payment_status` (`PaymentStatus`): Paid or Due for
 *   Cash; Awaiting payment, Partially paid, Paid or Link expired for Online.
 * - `gateway_reference`: the payment gateway's id of the bill's current payment link (online only).
 *   `gateway_transaction_no`: the gateway's transaction number once money arrived; it replaces the
 *   transaction number staff used to type into the remarks.
 * - `delivery_at` is nullable only for bills saved before it existed; new bills always set it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sh_billing', function (Blueprint $table) {
            $table->timestampTz('delivery_at')->nullable()->after('billed_at');
            $table->unsignedBigInteger('paid_amount')->default(0)->after('amount');
            $table->unsignedBigInteger('online_payable_amount')->nullable()->after('paid_amount');
            $table->string('payment_method')->after('paid_amount')->index();
            $table->string('payment_status')->after('payment_method')->index();
            $table->string('gateway_reference', 100)->nullable()->after('payment_status');
            $table->string('gateway_transaction_no', 100)->nullable()->after('gateway_reference');
        });

        DB::statement('ALTER TABLE sh_billing ADD CONSTRAINT sh_billing_paid_amount_check CHECK (paid_amount <= amount)');
        DB::statement('ALTER TABLE sh_billing ADD CONSTRAINT sh_billing_online_payable_amount_check CHECK (online_payable_amount <= amount)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE sh_billing DROP CONSTRAINT sh_billing_online_payable_amount_check');
        DB::statement('ALTER TABLE sh_billing DROP CONSTRAINT sh_billing_paid_amount_check');

        Schema::table('sh_billing', function (Blueprint $table) {
            $table->dropColumn([
                'delivery_at', 'paid_amount', 'online_payable_amount', 'payment_method', 'payment_status', 'gateway_reference',
                'gateway_transaction_no',
            ]);
        });
    }
};

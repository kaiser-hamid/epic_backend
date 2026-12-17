<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every amount received on a bill or paid back, one row each (the payment ledger): what was paid when it was
     * saved (`initial`), each due collected later
     * (`due_collection`), and each refund paid at the counter (`refund`). The bill's `paid_amount` is always what was
     * received minus what was refunded, kept in the same transaction. `kind` is
     * `BillingPaymentKind`, `method` is `PaymentMethod`; amounts are integer paisa, never 0. An Other Payment names its
     * `provider` (`PaymentProvider`) and the provider's `transaction_id`; both are null on cash. A transaction id is
     * unique per provider (two providers may issue the same id), so one provider payment is never taken twice; cash rows
     * (both null) never clash. `received_by` is null
     * for a payment no user took (none yet). `idempotency_key` is the form's key of a counter collection, so a
     * resubmit never takes the money twice. Rows are never updated or deleted.
     */
    public function up(): void
    {
        Schema::create('sh_billing_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_id')->constrained('sh_billing');
            $table->foreignId('branch_id')->constrained('sh_branches');
            $table->string('kind');
            $table->string('method');
            $table->unsignedBigInteger('amount');
            $table->string('provider', 30)->nullable();
            $table->string('transaction_id', 100)->nullable();
            $table->string('remarks', 500)->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users');
            $table->timestampTz('received_at');
            $table->string('idempotency_key')->nullable()->unique();
            $table->timestampsTz();

            $table->unique(['provider', 'transaction_id']);
            $table->index('billing_id');
            $table->index(['branch_id', 'kind', 'received_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sh_billing_payments ADD CONSTRAINT sh_billing_payments_amount_check CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_billing_payments');
    }
};

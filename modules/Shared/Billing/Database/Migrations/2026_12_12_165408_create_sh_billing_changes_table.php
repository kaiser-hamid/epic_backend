<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The history of an issued bill: one row per change made after it was saved (`kind`, `InvoiceChangeKind`), with
     * the values before and after in `details` (`{old: {...}, new: {...}}`), the optional `reason`, who made it and
     * when. Rows are never updated or deleted. The billing reports read it, so its branch is kept with it.
     */
    public function up(): void
    {
        Schema::create('sh_billing_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_id')->constrained('sh_billing');
            $table->foreignId('branch_id')->constrained('sh_branches');
            $table->string('kind');
            $table->string('reason', 500)->nullable();
            $table->jsonb('details');
            $table->foreignId('created_by')->constrained('users');
            $table->timestampsTz();

            $table->index('billing_id');
            $table->index(['branch_id', 'kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_billing_changes');
    }
};

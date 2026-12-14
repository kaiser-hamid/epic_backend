<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Post Order Discount (plan §2.3).
 *
 * `sh_billing_items.extra_discount_amount`: the line's share of the extra discount the cash in-charge gave on top of
 * the bill's policy, in paisa (0 when none). It is part of the line's `discount_amount`, so the policy's part is
 * `discount_amount − rounding_discount_amount − extra_discount_amount`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sh_billing_items', function (Blueprint $table) {
            $table->unsignedBigInteger('extra_discount_amount')->default(0)->after('rounding_discount_amount');
        });
    }

    public function down(): void
    {
        Schema::table('sh_billing_items', function (Blueprint $table) {
            $table->dropColumn('extra_discount_amount');
        });
    }
};

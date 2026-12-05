<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The lists a discount policy checks its code against (`DiscountMemberList`: EHCL employees, labs, special doctors
 * and medical wards, thesis): a code unique within its list and the name the bill shows and keeps. Kept by the
 * marketing team; only an active member can be used on a bill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_discount_members', function (Blueprint $table) {
            $table->id();
            $table->string('list');
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('remark')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(['list', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_discount_members');
    }
};

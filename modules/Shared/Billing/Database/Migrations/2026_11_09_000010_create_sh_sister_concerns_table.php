<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EPIC sister concerns, the discount reference of the Sister Concern policy (`DiscountReferenceType::SisterConcern`,
 * morph alias `sh.sister_concern`): a unique generated code (`SCN0001`: the list's three-letter prefix and a four-digit
 * counter; kept by deleted rows) and the name the bill shows. Kept by the marketing team under Config > Marketing; only
 * an active one can be picked on a bill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_sister_concerns', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->string('address')->nullable();
            $table->string('phone', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_sister_concerns');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corporates, the discount reference of the Corporate policy (`DiscountReferenceType::Corporate`, morph alias
 * `sh.corporate`): a unique generated code (`COR0001`: the list's three-letter prefix and a four-digit counter; kept by
 * deleted rows) and the name the bill shows. Kept by the marketing team under Config > Marketing; only an active one
 * can be picked on a bill. `scope` (`CorporateScope`: `discount`, `pre_health_checkup`, `both`) is what it is engaged
 * for: the Corporate Patient discount lists only `discount` / `both`, Marketing > Corporate Checkups only
 * `pre_health_checkup` / `both` (their address is the patient's address on a checkup bill).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_corporates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->string('address')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('scope', 20)->default('discount')->index();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_corporates');
    }
};

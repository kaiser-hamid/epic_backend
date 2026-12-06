<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Directors and shareholders (`kind`: `DirectorShareholderKind`), the discount reference of the three Director &
 * Shareholder policies (`DiscountReferenceType::DirectorShareholder`, morph alias `sh.director_shareholder`): a unique
 * generated code (`DSH0001`: the list's three-letter prefix and a four-digit counter; kept by deleted rows) and the
 * name the bill shows. Kept by the marketing team under Config > Marketing; only an active one can be picked on a bill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_director_shareholders', function (Blueprint $table) {
            $table->id();
            $table->string('kind')->index();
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
        Schema::dropIfExists('sh_director_shareholders');
    }
};

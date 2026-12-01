<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The departments (specialties) referring doctors belong to. `numbering_code` is the two letters in the
 * middle of a doctor code (`D` + numbering code + a five-digit counter per department, e.g. `DMD00001`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_doctor_departments', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('title');
            $table->string('numbering_code', 2)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_doctor_departments');
    }
};

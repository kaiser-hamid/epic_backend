<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The reserved (VIP) three-digit numbers of test item codes. One row reserves the number in every department:
 * `100` keeps `BC100`, `SR100`… out of the generated codes, to be picked by hand on the Add exam form.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_reserve_exam_codes', function (Blueprint $table) {
            $table->id();
            $table->char('number', 3)->unique();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_reserve_exam_codes');
    }
};

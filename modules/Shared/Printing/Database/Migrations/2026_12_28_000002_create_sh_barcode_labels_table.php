<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Barcode and label designs for the GoDEX label printers. `code` is what the print code looks a design up by
 * (`LabelCode`; kept by deleted rows), `type` is `barcode` or `label` (`BarcodeLabelType`) and `ezpx` is the design's
 * EZPL commands with its `^Vxx` variables, as exported from GoLabel. The first designs come from `BarcodeLabelSeeder`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_barcode_labels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->string('type', 20);
            $table->text('ezpx');
            $table->timestampsTz();
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_barcode_labels');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An exam's sample collections (legacy Extra Exam; Additional Settings > Sample Collections). Billing and Lab collect
 * an exam with active rows as these, each a catalog exam (`part_item_id`) collected with its tubes and needles at
 * `sequence` (legacy SCN: 1 = the first draw, 2, 3… later draws, up to the exam's `collection_times`; exams of a bill
 * at one sequence share a needle), in its own tube when `own_tube` (legacy SCI), and reported together on the exam's
 * page. An exam listing other exams is a panel (GTT); an exam
 * drawn later lists only itself, with its sequence. One level only: a panel is never part of another panel. An
 * inactive row (`is_active` off) is kept but ignored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_test_item_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_item_id')->constrained('sh_test_items');
            $table->foreignId('part_item_id')->constrained('sh_test_items');
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->boolean('own_tube')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position');
            $table->timestampsTz();

            $table->unique(['test_item_id', 'position']);
            $table->index('part_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_test_item_collections');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An exam's sample collections (legacy Extra Exam; Additional Settings > Sample Collections). An exam that lists any
 * is a panel (GTT): billing and Lab collect it as these, each a catalog exam (`part_item_id`) collected at
 * `collection_time_id` (null = the first draw), in its own tube when `own_tube` (legacy SCI), and reported together on
 * the panel's page. One level only: a part never has sample collections of its own, except that an exam may list
 * itself (to be drawn again later).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_test_item_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_item_id')->constrained('sh_test_items');
            $table->foreignId('part_item_id')->constrained('sh_test_items');
            $table->foreignId('collection_time_id')->nullable()->constrained('sh_collection_times');
            $table->boolean('own_tube')->default(false);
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

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An exam's service items (legacy Default Service; Additional Settings > Vacuette & Needle): the tubes and needles
 * (`consumable` items) it is collected with, in order. Billing adds the active ones from its collection plan
 * (`CollectionPlanner`): a LAB No per active tube at each collection, and the listed needle (the child one for a
 * patient under 1 year when listed). No active tube: the patient brings the sample. No active needle: none is drawn.
 * An inactive row (`is_active` off) is kept but ignored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_test_item_service_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_item_id')->constrained('sh_test_items');
            $table->foreignId('service_item_id')->constrained('sh_test_items');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position');
            $table->timestampsTz();

            $table->unique(['test_item_id', 'service_item_id']);
            $table->index('service_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_test_item_service_items');
    }
};

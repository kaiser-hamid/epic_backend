<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The photos of a bill's prescription (1 to 5 on every new bill), kept in `sh_files`, in the order they were
     * taken (`position`, from 1). Bills saved before Capture Prescription have none.
     */
    public function up(): void
    {
        Schema::create('sh_billing_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_id')->constrained('sh_billing');
            $table->foreignId('file_id')->unique()->constrained('sh_files');
            $table->unsignedSmallInteger('position');
            $table->timestampsTz();

            $table->unique(['billing_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_billing_documents');
    }
};

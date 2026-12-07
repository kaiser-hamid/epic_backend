<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The photo of the bill's document (Capture Doc), kept in `sh_files`. Every new bill has one; bills saved before
     * Capture Doc have none.
     */
    public function up(): void
    {
        Schema::table('sh_billing', function (Blueprint $table) {
            $table->foreignId('document_file_id')->nullable()->constrained('sh_files');
        });
    }

    public function down(): void
    {
        Schema::table('sh_billing', function (Blueprint $table) {
            $table->dropConstrainedForeignId('document_file_id');
        });
    }
};

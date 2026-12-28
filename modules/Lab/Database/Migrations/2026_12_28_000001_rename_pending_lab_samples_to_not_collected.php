<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A tube waiting for the phlebotomist is `not_collected` (was `pending`).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('lab_samples')->where('status', 'pending')->update(['status' => 'not_collected']);
    }

    public function down(): void
    {
        DB::table('lab_samples')->where('status', 'not_collected')->update(['status' => 'pending']);
    }
};

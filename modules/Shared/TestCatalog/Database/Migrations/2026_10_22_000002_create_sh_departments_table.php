<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The middle of the catalog: Test Type › Department › Test Item. `test_type` (`TestType`) decides the bill copy
 * and the module that owns the items; `kind` (`DepartmentKind`) whether its items open that module's record
 * (`process`) or are charges only (`charge`). `numbering_code` is the two letters its test item codes start with
 * (`BC` + a three-digit counter, e.g. `BC001`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sh_departments', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('numbering_code', 2)->unique();
            $table->string('name')->index();
            $table->string('test_type')->index();
            $table->string('kind')->default('process');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_departments');
    }
};

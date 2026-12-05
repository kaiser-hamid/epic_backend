<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether each patient type (`PatientType`, by its value) is offered on the bill, and its place in the dropdown.
 * A disabled type is still listed, greyed out, and refused on save. The rows are part of the schema (every type
 * must have one), inserted here in the order of `docs/discount/discount-policy-updates.csv`, HN Card last; HN Card
 * and Hospital Staff are disabled until their cards and rates exist. Re-running leaves edited rows alone.
 */
return new class extends Migration
{
    /**
     * @var list<array{0: string, 1: bool}> [patient type value, is active], in dropdown order
     */
    private const array TYPES = [
        ['general', true],
        ['staff', true],
        ['doctor', true],
        ['corporate', true],
        ['lab_to_lab', true],
        ['sister_concern', true],
        ['vendor', true],
        ['special_doctor', true],
        ['known_customer', true],
        ['director', true],
        ['hospital_staff', false],
        ['hn_card', false],
    ];

    public function up(): void
    {
        Schema::create('sh_patient_types', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        $now = now();

        foreach (self::TYPES as $index => [$code, $isActive]) {
            DB::table('sh_patient_types')->insertOrIgnore([
                'code' => $code,
                'sort_order' => $index + 1,
                'is_active' => $isActive,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_patient_types');
    }
};

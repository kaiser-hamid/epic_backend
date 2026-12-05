<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The discount table (`docs/discount/epic_discount_policy.csv`): one row per policy, each of one patient type
 * (`PatientType`), with one rate per discount group (`DiscountGroup`) in basis points (2500 = 25 %); a null rate
 * means that group is not discounted. A bill under a patient type may apply one of that type's active policies.
 * Seeded by `DiscountPolicySeeder`.
 *
 * `is_custom`: the cashier types the discount (amount or %) on the bill instead of the group rates. `reference_type`
 * (`DiscountReferenceType`, nullable): the bill must name the record the discount is given for. `approval` (`DiscountApproval`,
 * nullable): the bill's discount waits for the cash in-charge holding that approval's permission.
 */
return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const array RATE_COLUMNS = [
        'pathology_regular_bp', 'pathology_special_bp', 'imaging_bp', 'ct_mri_bp', 'vaccination_bp',
        'physiotherapy_bp', 'daycare_bp', 'blood_bank_bp', 'outsourcing_bp',
    ];

    public function up(): void
    {
        Schema::create('sh_discount_policies', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('patient_type')->index();
            $table->unsignedSmallInteger('sort_order')->default(0);

            foreach (self::RATE_COLUMNS as $column) {
                $table->unsignedSmallInteger($column)->nullable();
            }

            $table->boolean('is_custom')->default(false);
            $table->string('reference_type')->nullable();
            $table->string('approval')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_discount_policies');
    }
};

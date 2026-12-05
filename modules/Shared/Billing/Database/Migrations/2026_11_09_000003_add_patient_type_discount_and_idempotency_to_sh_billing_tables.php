<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bills get a patient type (`PatientType`) with its conditional fields, a discount breakdown, and an idempotency key
 * so a resubmitted form never saves a second bill.
 *
 * The patient type's fields (`PatientTypeField`): `hn_card_no` (HN Card); `discount_reference_code` with its
 * `discount_reference_name` snapshot (the corporate, director or shareholder, sister concern or vendor the discount
 * comes through) and `corporate_patient_id` (Corporate); `discount_employee_id` (Staff: the staff member whose
 * discount the patient uses); `discount_doctor_id` (Doctors).
 *
 * Each line snapshots its item's test type, item kind (`TestItemKind`), whether it opened the test type module's
 * record (its department was a `process` one) and its discount group, so later catalog changes never alter the bill
 * (a Blood Bank process line belongs to the bill's Blood Bank case). Exam lines carry a `delivery_status`
 * (`DeliveryStatus`) and, when the exam has delivery hours, their own `delivery_at`; other lines have neither.
 *
 * Money stays integer paisa: `amount` remains the payable (floored to 10 taka), so `subtotal_amount` −
 * `discount_amount` = `amount`. The cut-off from flooring is extra line discount: each line's `discount_amount`
 * includes its `rounding_discount_amount`, and its `discount_rate_bp` is the effective rate (discount ÷ amount).
 * `sh_billing_discounts` keeps the applied policy's name and rates (group → bp), and `amount` the policy's part
 * only (without rounding).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sh_billing', function (Blueprint $table) {
            $table->string('patient_type')->after('branch_id')->index();
            $table->string('hn_card_no', 50)->nullable()->after('patient_type');
            $table->string('discount_reference_code', 30)->nullable()->after('hn_card_no');
            $table->string('discount_reference_name', 150)->nullable()->after('discount_reference_code');
            $table->string('corporate_patient_id', 50)->nullable()->after('discount_reference_name');
            $table->foreignId('discount_employee_id')->nullable()->after('corporate_patient_id')->constrained('users');
            $table->foreignId('discount_doctor_id')->nullable()->after('discount_employee_id')->constrained('sh_doctors');
            $table->uuid('idempotency_key')->nullable()->unique()->after('invoice_no');
            $table->unsignedBigInteger('subtotal_amount')->default(0)->after('discount_doctor_id');
            $table->unsignedBigInteger('discount_amount')->default(0)->after('subtotal_amount');
        });

        Schema::table('sh_billing_items', function (Blueprint $table) {
            $table->string('test_type')->after('test_item_id')->index();
            $table->string('item_kind')->default('exam')->after('test_type');
            $table->boolean('opens_record')->default(false)->after('item_kind');
            $table->string('discount_group')->nullable()->after('opens_record');
            $table->string('delivery_status')->nullable()->after('discount_group');
            $table->timestampTz('delivery_at')->nullable()->after('delivery_status');
            $table->unsignedSmallInteger('discount_rate_bp')->nullable()->after('amount');
            $table->unsignedBigInteger('discount_amount')->default(0)->after('discount_rate_bp');
            $table->unsignedBigInteger('rounding_discount_amount')->default(0)->after('discount_amount');
            $table->unsignedBigInteger('net_amount')->default(0)->after('rounding_discount_amount');
        });

        Schema::create('sh_billing_discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_id')->unique()->constrained('sh_billing');
            $table->foreignId('discount_policy_id')->constrained('sh_discount_policies');
            $table->string('name');
            $table->jsonb('rates');
            $table->unsignedBigInteger('amount');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_billing_discounts');

        Schema::table('sh_billing_items', function (Blueprint $table) {
            $table->dropIndex(['test_type']);
            $table->dropColumn([
                'test_type', 'item_kind', 'opens_record', 'discount_group', 'delivery_status', 'delivery_at', 'discount_rate_bp',
                'discount_amount', 'rounding_discount_amount', 'net_amount',
            ]);
        });

        Schema::table('sh_billing', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropIndex(['patient_type']);
            $table->dropConstrainedForeignId('discount_doctor_id');
            $table->dropConstrainedForeignId('discount_employee_id');
            $table->dropColumn([
                'patient_type', 'hn_card_no', 'discount_reference_code', 'discount_reference_name', 'corporate_patient_id', 'idempotency_key',
                'subtotal_amount', 'discount_amount',
            ]);
        });
    }
};

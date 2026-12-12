<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bills get a patient type (`PatientType`) with its conditional field, a discount breakdown, free-text remarks, and
 * an idempotency key so a resubmitted form never saves a second bill. A discount given for someone links that record
 * polymorphically (`discount_reference_type` = morph alias `sh.user`, `sh.lab` or `sh.special_doctor_ward`, and
 * `discount_reference_id`; no foreign key, as the table varies), so the discount reports group bills by it.
 *
 * The patient type's field (`PatientTypeField`): `hn_card_no` (HN Card, disabled for now). Other types carry no
 * code: the patient shows an ID card the cashier checks by hand, or the policy names a discount reference (above).
 *
 * Each line snapshots its item's test type, item kind (`TestItemKind`), whether it opened the test type module's
 * record (its department was a `process` one), its discount group and whether it was Discount Not Allowed (never
 * discounted, not even by rounding or an approval), so later catalog changes never alter the bill
 * (a Blood Bank process line belongs to the bill's Blood Bank case). Exam lines carry a `delivery_status`
 * (`DeliveryStatus`) and, when the exam has delivery hours, their own `delivery_at`; other lines have neither.
 * `proxy_name` is the exam's name for this bill only (Order Update), shown on screens and reports instead of the
 * catalog name; the catalog item never changes, and bill copies and the payment gateway keep the catalog name.
 *
 * Money stays integer paisa: `amount` remains the payable (floored to 10 taka), so `subtotal_amount` −
 * `discount_amount` = `amount`. The cut-off from flooring is extra line discount: each line's `discount_amount`
 * includes its `rounding_discount_amount`, and its `discount_rate_bp` is the effective rate (discount ÷ amount).
 *
 * `sh_billing_discounts` keeps the applied policy's name and rates (group → bp), and `amount` the policy's part now
 * in force (without rounding). A custom policy keeps the typed `custom_rate_bp` when a % was typed. A policy with a
 * reference keeps `reference_type` and the record's `reference_code` and `reference_name` as billed. A policy needing approval keeps `approval`
 * (`DiscountApproval`), `approval_status` (`DiscountApprovalStatus`), `requested_amount` (the policy part as saved),
 * and once decided `approved_amount`, `decided_by`, `decided_at`, `decision_remark`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sh_billing', function (Blueprint $table) {
            $table->string('patient_type')->after('branch_id')->index();
            $table->string('hn_card_no', 50)->nullable()->after('patient_type');
            $table->uuid('idempotency_key')->nullable()->unique()->after('invoice_no');
            $table->unsignedBigInteger('subtotal_amount')->default(0)->after('hn_card_no');
            $table->unsignedBigInteger('discount_amount')->default(0)->after('subtotal_amount');
            $table->text('remarks')->nullable()->after('discount_amount');
            $table->nullableMorphs('discount_reference');
        });

        Schema::table('sh_billing_items', function (Blueprint $table) {
            $table->string('test_type')->after('test_item_id')->index();
            $table->string('item_kind')->default('exam')->after('test_type');
            $table->boolean('opens_record')->default(false)->after('item_kind');
            $table->string('discount_group')->nullable()->after('opens_record');
            $table->boolean('discount_not_allowed')->default(false)->after('discount_group');
            $table->string('delivery_status')->nullable()->after('discount_not_allowed');
            $table->timestampTz('delivery_at')->nullable()->after('delivery_status');
            $table->unsignedSmallInteger('discount_rate_bp')->nullable()->after('amount');
            $table->unsignedBigInteger('discount_amount')->default(0)->after('discount_rate_bp');
            $table->unsignedBigInteger('rounding_discount_amount')->default(0)->after('discount_amount');
            $table->unsignedBigInteger('net_amount')->default(0)->after('rounding_discount_amount');
            $table->string('proxy_name')->nullable()->after('test_item_id');
        });

        Schema::create('sh_billing_discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_id')->unique()->constrained('sh_billing');
            $table->foreignId('discount_policy_id')->constrained('sh_discount_policies');
            $table->string('name');
            $table->jsonb('rates');
            $table->unsignedSmallInteger('custom_rate_bp')->nullable();
            $table->unsignedBigInteger('amount');
            $table->string('reference_type')->nullable();
            $table->string('reference_code', 30)->nullable();
            $table->string('reference_name', 150)->nullable();
            $table->string('approval')->nullable();
            $table->string('approval_status')->default('not_required')->index();
            $table->unsignedBigInteger('requested_amount')->default(0);
            $table->unsignedBigInteger('approved_amount')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_remark', 500)->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sh_billing_discounts');

        Schema::table('sh_billing_items', function (Blueprint $table) {
            $table->dropIndex(['test_type']);
            $table->dropColumn([
                'test_type', 'item_kind', 'opens_record', 'discount_group', 'discount_not_allowed', 'delivery_status', 'delivery_at', 'discount_rate_bp',
                'discount_amount', 'rounding_discount_amount', 'net_amount', 'proxy_name',
            ]);
        });

        Schema::table('sh_billing', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropIndex(['patient_type']);
            $table->dropMorphs('discount_reference');
            $table->dropColumn(['patient_type', 'hn_card_no', 'idempotency_key', 'subtotal_amount', 'discount_amount', 'remarks']);
        });
    }
};

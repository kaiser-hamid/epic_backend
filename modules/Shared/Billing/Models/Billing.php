<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\OnlinePaymentRequest;
use Modules\Shared\Billing\Database\Factories\BillingFactory;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\InvoiceAction;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Policies\BillingPolicy;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\TestCatalog\Enums\TestType;

#[Table('sh_billing')]
#[Fillable([
    'invoice_no', 'idempotency_key', 'patient_master_id', 'branch_id', 'patient_type', 'hn_card_no',
    'discount_reference_code', 'discount_reference_name', 'corporate_patient_id', 'discount_employee_id', 'discount_doctor_id',
    'subtotal_amount', 'discount_amount', 'rounding_amount', 'amount', 'paid_amount', 'payment_method', 'payment_status',
    'gateway_reference', 'gateway_transaction_no', 'status', 'billed_at', 'delivery_at', 'created_by',
])]
#[UseFactory(BillingFactory::class)]
#[UsePolicy(BillingPolicy::class)]
final class Billing extends Model
{
    /** @use HasFactory<BillingFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'patient_type' => PatientType::class,
            'status' => BillingStatus::class,
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'billed_at' => 'datetime',
            'delivery_at' => 'datetime',
        ];
    }

    /**
     * What is still owed on the bill, in paisa.
     */
    public function dueAmount(): int
    {
        return $this->amount - $this->paid_amount;
    }

    /**
     * Cash bills print with or without a due; online bills only once the gateway reported them fully paid.
     */
    public function isPrintable(): bool
    {
        return $this->payment_method === PaymentMethod::Cash || $this->dueAmount() === 0;
    }

    /**
     * An online bill still waiting for (part of) its money: its link may be (re)sent and its payment asked.
     */
    public function awaitsOnlinePayment(): bool
    {
        return $this->status === BillingStatus::Active
            && $this->payment_method === PaymentMethod::Online
            && $this->dueAmount() > 0;
    }

    /**
     * The buttons the bill form shows for this bill, decided here so the form never re-implements the rules.
     * A cancelled bill has none.
     *
     * @return list<InvoiceAction>
     */
    public function allowedActions(): array
    {
        if ($this->status === BillingStatus::Cancelled) {
            return [];
        }

        return match ($this->payment_status) {
            PaymentStatus::Paid, PaymentStatus::Due => [InvoiceAction::Print],
            PaymentStatus::AwaitingPayment, PaymentStatus::PartiallyPaid, PaymentStatus::LinkExpired => [
                InvoiceAction::Refresh,
                InvoiceAction::ResendLink,
            ],
        };
    }

    /**
     * What the payment gateway is told about the bill. Needs `patient` loaded.
     */
    public function onlinePaymentRequest(): OnlinePaymentRequest
    {
        return new OnlinePaymentRequest(
            billingId: $this->id,
            invoiceNo: $this->invoice_no,
            amount: $this->amount,
            dueAmount: $this->dueAmount(),
            phone: $this->patient->phone,
            gatewayReference: $this->gateway_reference,
        );
    }

    /**
     * The distinct test types of the bill's lines, in the order they first appear. Needs `items` loaded.
     *
     * @return list<TestType>
     */
    public function testTypes(): array
    {
        return $this->items
            ->map(fn (BillingItem $item): TestType => $item->test_type)
            ->unique(fn (TestType $testType): string => $testType->value)
            ->values()
            ->all();
    }

    /**
     * @return BelongsTo<PatientMaster, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(PatientMaster::class, 'patient_master_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The staff member whose discount the patient used (`PatientTypeField::DiscountEmployee`).
     *
     * @return BelongsTo<User, $this>
     */
    public function discountEmployee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_employee_id');
    }

    /**
     * The doctor whose discount the patient used (`PatientTypeField::DiscountDoctor`).
     *
     * @return BelongsTo<Doctor, $this>
     */
    public function discountDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'discount_doctor_id')->withTrashed();
    }

    /**
     * @return HasMany<BillingItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BillingItem::class, 'billing_id');
    }

    /**
     * @return HasOne<BillingReferral, $this>
     */
    public function referral(): HasOne
    {
        return $this->hasOne(BillingReferral::class, 'billing_id');
    }

    /**
     * @return HasOne<BillingDiscount, $this>
     */
    public function discount(): HasOne
    {
        return $this->hasOne(BillingDiscount::class, 'billing_id');
    }
}

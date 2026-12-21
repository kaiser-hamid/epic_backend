<?php

namespace Modules\Shared\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Database\Factories\BillingFactory;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\InvoiceAction;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentProvider;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Exceptions\CorporateCheckupBillLocked;
use Modules\Shared\Billing\Exceptions\CorporateCheckupDueLocked;
use Modules\Shared\Billing\Exceptions\HealthPackageBillLocked;
use Modules\Shared\Billing\Policies\BillingPolicy;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Files\Models\StoredFile;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\TestCatalog\Enums\TestType;

#[Table('sh_billing')]
#[Fillable([
    'invoice_no', 'idempotency_key', 'patient_master_id', 'branch_id', 'patient_type', 'health_package_id',
    'health_package_name', 'corporate_employee_id', 'corporate_id', 'corporate_name', 'corporate_checkup_group_id',
    'hn_card_no', 'remarks',
    'discount_reference_type', 'discount_reference_id',
    'subtotal_amount', 'discount_amount', 'amount', 'paid_amount', 'payment_method', 'payment_status',
    'status', 'cancelled_at', 'cancelled_by', 'cancellation_reason',
    'billed_at', 'delivery_at', 'created_by',
])]
#[UseFactory(BillingFactory::class)]
#[UsePolicy(BillingPolicy::class)]
final class Billing extends Model
{
    /** @use HasFactory<BillingFactory> */
    use HasFactory, SoftDeletes;

    /** The payable is floored to 10 taka (paisa). */
    private const int PAYABLE_STEP = 1_000;

    /**
     * The test types of the bill with a test already taken; null until `ShowInvoice` asked (see `isCancellable()`).
     *
     * @var list<TestType>|null
     */
    private ?array $takenTestTypes = null;

    /** @var list<int>|null */
    private ?array $takenItemIds = null;

    private ?int $addedChangeId = null;

    private ?int $discountChangeId = null;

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
            'cancelled_at' => 'datetime',
            'billed_at' => 'datetime',
            'delivery_at' => 'datetime',
        ];
    }

    /**
     * What is still owed on the bill, in paisa: never below 0, and 0 once the bill is cancelled.
     */
    public function dueAmount(): int
    {
        if ($this->status === BillingStatus::Cancelled) {
            return 0;
        }

        return max(0, $this->amount - $this->paid_amount);
    }

    /**
     * What the patient is owed back, in paisa: everything paid on a cancelled bill (Order Cancel), else what was paid
     * past the payable. Refund Only pays it out.
     */
    public function refundDueAmount(): int
    {
        if ($this->status === BillingStatus::Cancelled) {
            return $this->paid_amount;
        }

        return max(0, $this->paid_amount - $this->amount);
    }

    /**
     * What was paid back on the bill so far (Refund Only), in paisa. Needs `payments` loaded.
     */
    public function refundedAmount(): int
    {
        return $this->payments
            ->filter(fn (BillingPayment $payment): bool => $payment->kind === BillingPaymentKind::Refund)
            ->sum('amount');
    }

    /**
     * The lowest payable a discount may leave: the paid amount raised to the next 10 taka, as payables are floored to
     * 10 taka (a larger approved discount never makes a refund).
     */
    public function paidPayable(): int
    {
        return intdiv($this->paid_amount + self::PAYABLE_STEP - 1, self::PAYABLE_STEP) * self::PAYABLE_STEP;
    }

    /**
     * For deciding a pending discount: `base_amount`, the amount of the lines the requested discount reached (a
     * typed % is a share of it), and `max_amount`, the largest discount allowed: never past those lines, and never
     * so large that the payable (floored to 10 taka) drops below the paid amount. Needs `items` loaded.
     *
     * @return array{base_amount: int, max_amount: int}
     */
    public function discountLimits(): array
    {
        // Lines an Exam Add put on the bill take their own decision on the change.
        $base = $this->activeItems()->sum(
            fn (BillingItem $item): int => $item->added_in_change_id === null && $item->discount_amount - $item->rounding_discount_amount > 0 ? $item->amount : 0,
        );
        $paid = $this->paidPayable();

        return ['base_amount' => $base, 'max_amount' => max(0, min($base, $this->subtotal_amount - $paid))];
    }

    /**
     * `discountLimits()` for the lines one Exam Add put on the bill: `base_amount`, the amount of its lines that asked
     * for a discount (a typed % is a share of it), and `max_amount`, the largest discount allowed on them while every
     * other line keeps its own. Needs `items` loaded.
     *
     * @return array{base_amount: int, max_amount: int}
     */
    public function additionDiscountLimits(int $changeId): array
    {
        $share = fn (BillingItem $item): int => $item->discount_amount - $item->rounding_discount_amount;
        $lines = $this->activeItems();
        $own = $lines->filter(fn (BillingItem $item): bool => $item->added_in_change_id === $changeId);
        $base = $own->sum(fn (BillingItem $item): int => $share($item) > 0 ? $item->amount : 0);
        $others = $lines->reject(fn (BillingItem $item): bool => $item->added_in_change_id === $changeId)->sum($share);
        $paid = $this->paidPayable();

        return ['base_amount' => $base, 'max_amount' => max(0, min($base, $this->subtotal_amount - $others - $paid))];
    }

    /**
     * The payment status from what is paid: `Paid` when nothing is owed, else `Due`.
     */
    public function settledPaymentStatus(): PaymentStatus
    {
        return PaymentStatus::for($this->amount, $this->paid_amount);
    }

    /**
     * Whether the bill's discount waits for the cash in-charge. Needs `discount` loaded.
     */
    public function hasPendingDiscount(): bool
    {
        return $this->discount?->isPending() ?? false;
    }

    /**
     * Records the Exam Add change just saved, so its response says which change to print. Not stored.
     */
    public function markAddedChange(int $changeId): static
    {
        $this->addedChangeId = $changeId;

        return $this;
    }

    public function addedChangeId(): ?int
    {
        return $this->addedChangeId;
    }

    /**
     * Records the Post Order Discount change just saved, so its response says which change to print. Not stored.
     */
    public function markDiscountChange(int $changeId): static
    {
        $this->discountChangeId = $changeId;

        return $this;
    }

    public function discountChangeId(): ?int
    {
        return $this->discountChangeId;
    }

    /**
     * The extra discount on the bill's active lines, given on top of its policy by Post Order Discount. Needs `items`.
     */
    public function extraDiscountAmount(): int
    {
        return (int) $this->activeItems()->sum('extra_discount_amount');
    }

    /**
     * Records the bill's lines whose test was already taken and their test types (`InvoiceCancellationGate`), so
     * `allowedActions()` offers Cancel only while there is none and Exam Cancel knows which lines may go. Set by
     * `ShowInvoice` on an active bill; not stored.
     *
     * @param  list<TestType>  $testTypes
     * @param  list<int>  $itemIds
     */
    public function markTaken(array $testTypes, array $itemIds): static
    {
        $this->takenTestTypes = $testTypes;
        $this->takenItemIds = $itemIds;

        return $this;
    }

    /**
     * The lines whose test was already taken, as `ShowInvoice` found them; null when not asked.
     *
     * @return list<int>|null
     */
    public function takenItemIds(): ?array
    {
        return $this->takenItemIds;
    }

    /**
     * The test types with a test already taken, as `ShowInvoice` found them; null when not asked.
     *
     * @return list<TestType>|null
     */
    public function takenTestTypes(): ?array
    {
        return $this->takenTestTypes;
    }

    /**
     * A Health Package Entry bill (it sold `health_package_name`): its lines and price are locked
     * (`HealthPackageBillLocked`).
     */
    public function isHealthPackageBill(): bool
    {
        return $this->health_package_id !== null;
    }

    /**
     * A Corp. Pre-health Entry bill (an employee's checkup for `corporate_name`): its lines and price are locked
     * (`CorporateCheckupBillLocked`) and its due is the company's (`CorporateCheckupDueLocked`).
     */
    public function isCorporateCheckupBill(): bool
    {
        return $this->corporate_employee_id !== null;
    }

    /**
     * Exam Cancel, Post Exam Add and Post Order Discount change a bill's lines or price: a health package or corporate
     * checkup bill refuses them.
     *
     * @throws HealthPackageBillLocked
     * @throws CorporateCheckupBillLocked
     */
    public function ensureLinesUnlocked(): void
    {
        if ($this->isHealthPackageBill()) {
            throw new HealthPackageBillLocked;
        }

        if ($this->isCorporateCheckupBill()) {
            throw new CorporateCheckupBillLocked;
        }
    }

    /**
     * Due Collection: a corporate checkup bill's due is settled by the company, never at the counter.
     *
     * @throws CorporateCheckupDueLocked
     */
    public function ensureDueCollectable(): void
    {
        if ($this->isCorporateCheckupBill()) {
            throw new CorporateCheckupDueLocked;
        }
    }

    /**
     * Whether the bill may be cancelled (Order Cancel): still active, and no test on it taken yet (as `ShowInvoice`
     * found through `InvoiceCancellationGate`; unknown counts as taken). Money paid on it doesn't stop it: it becomes
     * refund due.
     */
    public function isCancellable(): bool
    {
        return $this->status === BillingStatus::Active && $this->takenTestTypes === [];
    }

    /**
     * The buttons the bill form shows for this bill, decided here so the form never re-implements the rules
     * (who may press them is the Policy's). A cancelled bill has none; Cancel only on a bill `ShowInvoice` loaded.
     *
     * @return list<InvoiceAction>
     */
    public function allowedActions(): array
    {
        if ($this->status === BillingStatus::Cancelled) {
            return [];
        }

        $actions = [InvoiceAction::Print];

        return $this->isCancellable() ? [...$actions, InvoiceAction::Cancel] : $actions;
    }

    /**
     * The lines still on the bill (not cancelled by Exam Cancel), in the order loaded. Needs `items` loaded.
     *
     * @return Collection<int, BillingItem>
     */
    public function activeItems(): Collection
    {
        return $this->items->filter(fn (BillingItem $item): bool => $item->isActive())->values();
    }

    /**
     * The distinct test types of the bill's active lines, in the order they first appear. Needs `items` loaded.
     *
     * @return list<TestType>
     */
    public function testTypes(): array
    {
        return $this->activeItems()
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
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * The photos of the bill's prescription (Capture Prescription), in the order they were taken; none on bills
     * saved before it existed.
     *
     * @return BelongsToMany<StoredFile, $this>
     */
    public function documents(): BelongsToMany
    {
        return $this->belongsToMany(StoredFile::class, 'sh_billing_documents', 'billing_id', 'file_id')
            ->withPivot('position')
            ->withTimestamps()
            ->orderByPivot('position');
    }

    /**
     * @return HasMany<BillingItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BillingItem::class, 'billing_id');
    }

    /**
     * The bill's history: the changes made after it was saved.
     *
     * @return HasMany<BillingChange, $this>
     */
    public function changes(): HasMany
    {
        return $this->hasMany(BillingChange::class, 'billing_id');
    }

    /**
     * The payment ledger: every amount received on the bill or paid back; `paid_amount` is what was received minus
     * what was refunded.
     *
     * @return HasMany<BillingPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(BillingPayment::class, 'billing_id');
    }

    /**
     * Adds a row to the payment ledger. The caller raises `paid_amount` by the same amount (lowers it for a refund) in
     * the same transaction. A provider's transaction id is taken once only (unique per provider): a row with that
     * provider and id already saved, or saved meanwhile by another counter, is refused on `transaction_id`. The insert
     * runs in a savepoint, so after a clash the caller's transaction can still look the id up.
     *
     * @param  array{remarks?: ?string, provider?: ?PaymentProvider, transaction_id?: ?string, idempotency_key?: ?string, billing_change_id?: ?int}  $details
     *
     * @throws ValidationException when the provider's transaction id is already on a payment
     */
    public function recordPayment(
        BillingPaymentKind $kind,
        PaymentMethod $method,
        int $amount,
        ?User $receivedBy,
        array $details = [],
    ): BillingPayment {
        $attributes = [
            'branch_id' => $this->branch_id,
            'kind' => $kind,
            'method' => $method,
            'amount' => $amount,
            'received_by' => $receivedBy?->id,
            'received_at' => now(),
            ...$details,
        ];

        $provider = $details['provider'] ?? null;
        $transactionId = $details['transaction_id'] ?? null;

        if ($provider === null || $transactionId === null) {
            return $this->payments()->create($attributes);
        }

        if (BillingPayment::transactionIdTaken($provider, $transactionId)) {
            throw self::transactionIdTakenError($provider);
        }

        try {
            return DB::transaction(fn (): BillingPayment => $this->payments()->create($attributes));
        } catch (UniqueConstraintViolationException $exception) {
            if (BillingPayment::transactionIdTaken($provider, $transactionId)) {
                throw self::transactionIdTakenError($provider);
            }

            throw $exception;
        }
    }

    private static function transactionIdTakenError(PaymentProvider $provider): ValidationException
    {
        return ValidationException::withMessages([
            'transaction_id' => "This transaction ID is already used for another {$provider->label()} payment.",
        ]);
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

    /**
     * The record the discount was given for (`DiscountReferenceType`: a staff account `sh.user`, a lab `sh.lab`, a
     * special doctor or ward `sh.special_doctor_ward`), for the discount reports; null when the policy takes none.
     *
     * @return MorphTo<Model, $this>
     */
    public function discountReference(): MorphTo
    {
        return $this->morphTo();
    }
}

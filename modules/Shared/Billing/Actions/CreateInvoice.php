<?php

namespace Modules\Shared\Billing\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Exceptions\BranchInactive;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\InvoiceTestTypeHandler;
use Modules\Shared\Billing\Data\CreateInvoiceData;
use Modules\Shared\Billing\Data\DiscountReferenceEntry;
use Modules\Shared\Billing\Data\InvoiceItemData;
use Modules\Shared\Billing\Data\IssuedInvoice;
use Modules\Shared\Billing\Data\IssuedInvoiceLine;
use Modules\Shared\Billing\Data\PricedInvoice;
use Modules\Shared\Billing\Data\PricedLine;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Events\OnlineInvoiceIssued;
use Modules\Shared\Billing\Exceptions\CollectionItemMissing;
use Modules\Shared\Billing\Exceptions\CollectionItemsMismatch;
use Modules\Shared\Billing\Exceptions\DiscountPolicyNotAllowed;
use Modules\Shared\Billing\Exceptions\DiscountReferenceNotFound;
use Modules\Shared\Billing\Exceptions\DueNotAllowed;
use Modules\Shared\Billing\Exceptions\IdempotencyKeyReused;
use Modules\Shared\Billing\Exceptions\InvoiceNoTaken;
use Modules\Shared\Billing\Exceptions\PaidAmountExceedsPayable;
use Modules\Shared\Billing\Exceptions\PatientTypeInactive;
use Modules\Shared\Billing\Exceptions\UrgentDeliveryMismatch;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\DiscountPolicy;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Billing\Services\CollectionItemsResolver;
use Modules\Shared\Billing\Services\DiscountReferenceDirectory;
use Modules\Shared\Billing\Services\InfantRule;
use Modules\Shared\Billing\Services\InvoiceNumber;
use Modules\Shared\Billing\Services\InvoicePricer;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Files\Contracts\FileStore;
use Modules\Shared\Files\Models\StoredFile;
use Modules\Shared\Patient\Actions\RegisterPatient;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;
use Modules\Shared\TestCatalog\Enums\TestType;
use Spatie\LaravelData\Data;
use Throwable;

/**
 * Bills tests to a patient in the session's branch, registering the patient first when they are new.
 *
 * - The bill is raised under an offered patient type with that type's fields, and applies one of the type's
 *   discount policies: a General bill sent without one takes General Patient; any other type offering an active policy
 *   must pick one (`discount_policy_id`); a type offering none is billed without a discount. A type that allows no due (Corporate) must be paid in full. A custom policy needs the typed
 *   discount; a policy with a reference type needs an active record of it (a staff account, lab, special doctor or
 *   ward), linked to the bill polymorphically (`discount_reference`) with its code and name snapshotted. A policy needing
 *   approval saves its discount as pending: the cash in-charge decides it later (`ApproveInvoiceDiscount`,
 *   `RejectInvoiceDiscount`), and what is not approved becomes due.
 * - A bill may mix items of any test type. Each line snapshots the catalog rate, the item's kind and test type,
 *   whether it opens a record, its discount group and the discount it got (with its share of the bill's rounding),
 *   and the bill snapshots its discount policy's rates, so later catalog or policy changes never alter an issued
 *   bill.
 * - Exam lines get their delivery time (urgent hours when urgent). The bill's delivery time is the one sent, else the
 *   earliest exam line's; a bill whose lines have none needs one sent. Urgent lines must match the bill's urgent
 *   delivery item (`URGENT_DELIVERY_MISMATCH`).
 * - The needle and container lines (added on the form with Add Vacuette) must be exactly the ones the tests need
 *   (the butterfly needle for a patient under 1 year), else `COLLECTION_ITEMS_MISMATCH`: saving never adds them.
 * - For each test type with a `process` line on the bill whose module has a handler (Blood Bank), that handler
 *   validates its own fields first and opens its record from the saved bill, given all of that test type's lines,
 *   in the same transaction: the bill and the record exist together or not at all.
 * - Resubmitting the same `idempotency_key` returns the bill already saved, so a double click or a retry never
 *   creates a second bill (or a second case, or a second payment link).
 * - A cash bill records what was paid at the counter (`Paid` or `Due`). An online bill takes nothing there: its
 *   payment link charges the paid amount typed (`online_payable_amount`; the rest stays due) and, once saved, is
 *   texted to the patient in the background.
 * - The prescription photos (Capture Prescription, 1 to 5) are written to the `files` disk in the bill's transaction,
 *   once the bill has its number (their folder is named after it), recorded in `sh_files` and linked to the bill
 *   in `sh_billing_documents` in the order taken. If the bill is not saved, every photo already written is deleted
 *   again; a resubmitted form stores no second set.
 */
final class CreateInvoice
{
    /** Where prescription photos go on the `files` disk, then `{Y}/{m}/{d}/{invoice no}`. */
    private const string DOCUMENT_DIRECTORY = 'prescription';

    /**
     * @param  iterable<InvoiceTestTypeHandler>  $testTypeHandlers
     */
    public function __construct(
        private readonly RegisterPatient $registerPatient,
        private readonly InvoiceNumber $invoiceNumber,
        private readonly InvoicePricer $pricer,
        private readonly CurrentBranch $currentBranch,
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
        private readonly iterable $testTypeHandlers,
        private readonly IdempotencyGuard $idempotency,
        private readonly DiscountReferenceDirectory $discountReferences,
        private readonly InfantRule $infantRule,
        private readonly CollectionItemsResolver $collectionItems,
        private readonly FileStore $files,
    ) {}

    /**
     * @throws BranchInactive
     * @throws IdempotencyKeyReused
     * @throws PatientTypeInactive
     * @throws DiscountPolicyNotAllowed
     * @throws DiscountReferenceNotFound
     * @throws DueNotAllowed
     * @throws InvoiceNoTaken
     * @throws PaidAmountExceedsPayable
     * @throws UrgentDeliveryMismatch
     * @throws CollectionItemMissing
     * @throws CollectionItemsMismatch
     * @throws ValidationException
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, CreateInvoiceData $data): Billing
    {
        $branch = $this->currentBranch->get() ?? throw new BranchInactive;

        return $this->idempotency->once(
            'sh.billing.create',
            $actor->id,
            $data->idempotencyKey,
            // A retry uploads the same photos again as other temporary files: not a change of details.
            Arr::except($data->toArray(), ['idempotency_key', 'documents']),
            fn (): Billing => $this->create($actor, $data, $branch),
        );
    }

    /**
     * Runs once per form at a time (see IdempotencyGuard); a resubmitted form finds its bill already saved.
     *
     * @throws IdempotencyKeyReused
     * @throws PatientTypeInactive
     * @throws DiscountPolicyNotAllowed
     * @throws DiscountReferenceNotFound
     * @throws DueNotAllowed
     * @throws InvoiceNoTaken
     * @throws PaidAmountExceedsPayable
     * @throws UrgentDeliveryMismatch
     * @throws CollectionItemMissing
     * @throws CollectionItemsMismatch
     * @throws ValidationException
     */
    private function create(User $actor, CreateInvoiceData $data, Branch $branch): Billing
    {
        $saved = $this->savedUnderKey($actor, $data->idempotencyKey);

        if ($saved !== null) {
            return $saved;
        }

        $priced = $this->pricer->price(
            $data->items,
            $data->patientType,
            $data->discountPolicyId,
            $data->deliveryAt,
            $data->customDiscountAmount,
            $data->customDiscountRateBp,
        );

        $this->ensureCollectionItems($data, $priced);

        if ($priced->discountPolicy === null && $this->offersDiscount($data->patientType)) {
            throw ValidationException::withMessages(['discount_policy_id' => 'Select a discount.']);
        }

        if ($priced->discountPolicy?->is_custom && $priced->customDiscount === null) {
            throw ValidationException::withMessages(['custom_discount_amount' => 'Enter the discount amount or percent.']);
        }

        if ($priced->urgentDeliveryMismatch !== null) {
            throw new UrgentDeliveryMismatch($priced->urgentDeliveryMismatch);
        }

        if ($priced->deliveryAt === null) {
            throw ValidationException::withMessages([
                'delivery_at' => 'No test on this bill has a delivery time; enter the delivery date.',
            ]);
        }

        if ($data->paidAmount > $priced->totals->amount) {
            throw new PaidAmountExceedsPayable;
        }

        if ($data->paymentMethod === PaymentMethod::Online) {
            $this->ensurePayableOnline($data);
        }

        if ($data->paidAmount < $priced->totals->amount && ! $data->patientType->allowsDue()) {
            throw new DueNotAllowed;
        }

        $reference = $this->discountReference($priced, $data->discountReferenceId);
        $handlers = $this->handlersFor($priced->recordTestTypes());
        $details = $this->testTypeDetails($handlers, $data->testTypeDetails);

        /** @var list<StoredFile> $written the photos on the disk so far, deleted again if the bill is not saved */
        $written = [];

        try {
            $billing = DB::transaction(function () use ($actor, $data, $branch, $priced, $reference, $handlers, $details, &$written): Billing {
                return $this->save($actor, $data, $branch, $priced, $reference, $handlers, $details, $written);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->discardAll($written);

            return $this->afterUniqueViolation($actor, $data, $exception);
        } catch (Throwable $exception) {
            $this->discardAll($written);

            throw $exception;
        }

        return $this->showInvoice->get($billing);
    }

    /**
     * A clash on save that the checks before it could not see: the same form saved meanwhile (when the guard ran
     * without Redis) answers with its bill, and a typed vendor number taken meanwhile is refused. Any other clash is
     * unexpected and rethrown.
     *
     * @throws IdempotencyKeyReused
     * @throws InvoiceNoTaken
     */
    private function afterUniqueViolation(User $actor, CreateInvoiceData $data, UniqueConstraintViolationException $exception): Billing
    {
        $saved = $this->savedUnderKey($actor, $data->idempotencyKey);

        if ($saved !== null) {
            return $saved;
        }

        if ($data->invoiceNo !== null && Billing::withTrashed()->where('invoice_no', $data->invoiceNo)->exists()) {
            throw new InvoiceNoTaken;
        }

        throw $exception;
    }

    /**
     * @param  list<InvoiceTestTypeHandler>  $handlers
     * @param  array<string, Data>  $details  test type value => what its handler validated
     *
     * @throws InvoiceNoTaken
     */
    private function save(
        User $actor,
        CreateInvoiceData $data,
        Branch $branch,
        PricedInvoice $priced,
        ?DiscountReferenceEntry $reference,
        array $handlers,
        array $details,
        array &$written,
    ): Billing {
        if ($data->invoiceNo !== null && Billing::withTrashed()->where('invoice_no', $data->invoiceNo)->exists()) {
            throw new InvoiceNoTaken;
        }

        $patient = $data->patient === null
            ? PatientMaster::query()->findOrFail($data->patientId)
            : $this->registerPatient->handle($actor, $data->patient);

        $totals = $priced->totals;
        $isOnline = $data->paymentMethod === PaymentMethod::Online;

        $billing = Billing::create([
            'invoice_no' => $data->invoiceNo ?? $this->invoiceNumber->next($branch),
            'idempotency_key' => $data->idempotencyKey,
            'patient_master_id' => $patient->id,
            'branch_id' => $branch->id,
            'patient_type' => $priced->patientType,
            ...$data->patientTypeFields(),
            'remarks' => $data->remarks,
            'discount_reference_type' => $reference?->type->morphAlias(),
            'discount_reference_id' => $reference?->id,
            'subtotal_amount' => $totals->subtotalAmount,
            'discount_amount' => $totals->discountAmount,
            'amount' => $totals->amount,
            'paid_amount' => $isOnline ? 0 : $data->paidAmount,
            'online_payable_amount' => $isOnline ? $data->paidAmount : null,
            'payment_method' => $data->paymentMethod,
            'payment_status' => PaymentStatus::initial($data->paymentMethod, $totals->amount, $isOnline ? 0 : $data->paidAmount),
            'status' => BillingStatus::Active,
            'billed_at' => $priced->billedAt,
            'delivery_at' => $priced->deliveryAt,
            'created_by' => $actor->id,
        ]);

        if ($billing->paid_amount > 0) {
            $billing->recordPayment(BillingPaymentKind::Initial, PaymentMethod::Cash, $billing->paid_amount, $actor);
        }

        $lines = array_map(fn (PricedLine $line): array => [
            'test_item_id' => $line->testItemId,
            'test_type' => $priced->testTypeOf($line->testItemId),
            'item_kind' => $line->kind,
            'opens_record' => $priced->opensRecord($line->testItemId),
            'discount_group' => $line->discountGroup,
            'discount_not_allowed' => $line->discountNotAllowed,
            'delivery_status' => $priced->deliveryOf($line->testItemId)->status,
            'delivery_at' => $priced->deliveryOf($line->testItemId)->deliveryAt,
            'quantity' => $line->quantity,
            'rate' => $line->rate,
            'amount' => $line->amount,
            'discount_rate_bp' => $line->discountRateBp,
            'discount_amount' => $line->discountAmount,
            'rounding_discount_amount' => $line->roundingDiscountAmount,
            'net_amount' => $line->netAmount,
        ], $totals->lines);

        $billing->items()->createMany($lines);
        $billing->referral()->create($data->referral->toArray());

        $policy = $priced->discountPolicy;

        $discount = $policy === null ? null : $billing->discount()->create([
            'discount_policy_id' => $policy->id,
            'name' => $policy->name,
            'rates' => $policy->rates()->toArray(),
            'custom_rate_bp' => $priced->customDiscount?->typedAsRate ? $priced->customDiscount->rateBp : null,
            'amount' => $totals->policyDiscountAmount,
            'reference_type' => $reference?->type,
            'reference_code' => $reference?->code,
            'reference_name' => $reference?->name,
            'approval' => $policy->approval,
            'approval_status' => $policy->approval !== null && $totals->policyDiscountAmount > 0
                ? DiscountApprovalStatus::Pending
                : DiscountApprovalStatus::NotRequired,
            'requested_amount' => $totals->policyDiscountAmount,
        ]);

        $documents = $this->storeDocuments($actor, $billing, $data->documents, $written);

        $this->auditLogger->record(AuditAction::InvoiceCreated, $billing, newValues: [
            ...$billing->only([
                'invoice_no', 'patient_master_id', 'patient_type', 'hn_card_no', 'remarks', 'subtotal_amount', 'discount_amount',
                'amount', 'paid_amount', 'online_payable_amount', 'payment_method', 'payment_status', 'delivery_at',
            ]),
            'discount_policy' => $discount === null ? null : [
                'id' => $policy->id,
                'name' => $policy->name,
                'rates' => $policy->rates()->toArray(),
                ...$discount->only(['custom_rate_bp', 'amount', 'reference_type', 'reference_code', 'reference_name', 'approval', 'approval_status']),
            ],
            'items' => $lines,
            'referral' => $data->referral->toArray(),
            'documents' => array_map(
                fn (StoredFile $file): array => $file->only(['id', 'path', 'mime_type', 'size']),
                $documents,
            ),
        ]);

        foreach ($handlers as $handler) {
            $testType = $handler->testType();
            $testTypeLines = array_values(array_filter(
                $totals->lines,
                fn (PricedLine $line): bool => $priced->testTypeOf($line->testItemId) === $testType,
            ));

            $handler->issued($actor, $this->issued($billing, $patient, $testTypeLines), $details[$testType->value]);
        }

        if ($billing->awaitsOnlinePayment()) {
            OnlineInvoiceIssued::dispatch($billing->id);
        }

        return $billing;
    }

    /**
     * Writes the prescription photos under `prescription/{Y}/{m}/{d}/{invoice no}` (the bill's date; the number in
     * lowercase, any character but a-z, 0-9, `-` and `_` turned into `-`, so it never makes another folder), records
     * them in `sh_files` and links them to the bill in the order taken. Each written file goes into `$written` at
     * once, so the caller can delete it if the bill is not saved.
     *
     * @param  list<UploadedFile>  $uploads
     * @param  list<StoredFile>  $written
     * @return list<StoredFile>
     */
    private function storeDocuments(User $actor, Billing $billing, array $uploads, array &$written): array
    {
        $folder = preg_replace('/[^a-z0-9_-]/', '-', Str::lower($billing->invoice_no));
        $directory = self::DOCUMENT_DIRECTORY.'/'.$billing->billed_at->format('Y/m/d').'/'.$folder;
        $stored = [];

        foreach ($uploads as $index => $upload) {
            $file = $this->files->put($upload, $directory, $actor);
            $written[] = $file;
            $file->save();
            $billing->documents()->attach($file->id, ['position' => $index + 1]);
            $stored[] = $file;
        }

        return $stored;
    }

    /**
     * @param  list<StoredFile>  $files
     */
    private function discardAll(array $files): void
    {
        foreach ($files as $file) {
            $this->files->discard($file);
        }
    }

    /**
     * The bill's needle and container lines are the ones its tests need.
     *
     * @throws CollectionItemMissing
     * @throws CollectionItemsMismatch
     */
    private function ensureCollectionItems(CreateInvoiceData $data, PricedInvoice $priced): void
    {
        $lines = array_map(
            fn (InvoiceItemData $item): array => ['item' => $priced->testItems[$item->testItemId], 'quantity' => $item->quantity],
            $data->items,
        );

        if (! $this->collectionItems->matches($lines, $this->forInfant($data))) {
            throw new CollectionItemsMismatch;
        }
    }

    /**
     * Whether the patient is under 1 year today, so the bill's needle is the butterfly one.
     */
    private function forInfant(CreateInvoiceData $data): bool
    {
        $today = CarbonImmutable::today();

        if ($data->patient !== null) {
            return $this->infantRule->applies($data->patient->ageYears, $data->patient->dateOfBirth, $today);
        }

        $patient = PatientMaster::query()->findOrFail($data->patientId);

        return $this->infantRule->applies($patient->age_years, $patient->date_of_birth, $today);
    }

    /**
     * An online bill is paid only through its link, which charges the paid amount typed (the rest stays due), and
     * the link needs the patient's phone.
     *
     * @throws ValidationException
     */
    private function ensurePayableOnline(CreateInvoiceData $data): void
    {
        if ($data->paidAmount === 0) {
            throw ValidationException::withMessages([
                'paid_amount' => 'Enter the amount the patient pays through the online payment link.',
            ]);
        }

        $phone = $data->patient === null
            ? PatientMaster::query()->whereKey($data->patientId)->value('phone')
            : $data->patient->phone;

        if (blank($phone)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Online payment texts a payment link to the patient; enter the patient\'s phone number.',
            ]);
        }
    }

    /**
     * Whether the patient type offers an active discount policy, which the bill must then apply.
     */
    private function offersDiscount(PatientType $patientType): bool
    {
        return DiscountPolicy::query()->where('patient_type', $patientType)->where('is_active', true)->exists();
    }

    /**
     * The record the discount is given for; null when the policy takes no reference (one is then refused).
     *
     * @throws ValidationException
     * @throws DiscountReferenceNotFound
     */
    private function discountReference(PricedInvoice $priced, ?int $id): ?DiscountReferenceEntry
    {
        $type = $priced->discountPolicy?->reference_type;

        if ($type === null) {
            if ($id !== null) {
                throw ValidationException::withMessages(['discount_reference_id' => 'This discount takes no reference.']);
            }

            return null;
        }

        if ($id === null) {
            throw ValidationException::withMessages(['discount_reference_id' => "Pick the {$type->codeLabel()}."]);
        }

        return $this->discountReferences->find($type, $id) ?? throw new DiscountReferenceNotFound($type);
    }

    /**
     * The bill this user already saved under the key, or null when the key is new.
     *
     * @throws IdempotencyKeyReused
     */
    private function savedUnderKey(User $actor, string $idempotencyKey): ?Billing
    {
        $billing = Billing::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($billing !== null && $billing->created_by !== $actor->id) {
            throw new IdempotencyKeyReused;
        }

        return $billing === null ? null : $this->showInvoice->get($billing);
    }

    /**
     * The handlers of the test types that open a record from the bill.
     *
     * @param  list<TestType>  $testTypes
     * @return list<InvoiceTestTypeHandler>
     */
    private function handlersFor(array $testTypes): array
    {
        $handlers = [];

        foreach ($this->testTypeHandlers as $handler) {
            if (in_array($handler->testType(), $testTypes, true)) {
                $handlers[] = $handler;
            }
        }

        return $handlers;
    }

    /**
     * `test_type_details` holds the fields of the modules that open a record from the bill; each handler validates
     * it. A bill whose record-opening items have no module handler (Lab, Imaging) takes none: empty details are
     * ignored, filled ones refused.
     *
     * @param  list<InvoiceTestTypeHandler>  $handlers
     * @param  array<string, mixed>|null  $details
     * @return array<string, Data> test type value => validated details
     *
     * @throws ValidationException
     */
    private function testTypeDetails(array $handlers, ?array $details): array
    {
        if ($handlers === []) {
            if ($details !== null && $details !== []) {
                throw ValidationException::withMessages(['test_type_details' => 'This bill takes no test type details.']);
            }

            return [];
        }

        $validated = [];

        foreach ($handlers as $handler) {
            try {
                $validated[$handler->testType()->value] = $handler->validateDetails($details);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages(collect($exception->errors())
                    ->mapWithKeys(fn (array $messages, string $key): array => ["test_type_details.{$key}" => $messages])
                    ->all());
            }
        }

        return $validated;
    }

    /**
     * @param  list<PricedLine>  $lines
     */
    private function issued(Billing $billing, PatientMaster $patient, array $lines): IssuedInvoice
    {
        return new IssuedInvoice(
            billingId: $billing->id,
            invoiceNo: $billing->invoice_no,
            branchId: $billing->branch_id,
            patientId: $patient->id,
            patientNo: $patient->patient_no,
            amount: $billing->amount,
            billedAt: $billing->billed_at->toImmutable(),
            lines: array_map(fn (PricedLine $line): IssuedInvoiceLine => new IssuedInvoiceLine($line->testItemId, $line->quantity), $lines),
        );
    }
}

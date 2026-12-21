<?php

namespace Modules\Shared\Billing\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\InvoiceTestTypeHandler;
use Modules\Shared\Billing\Data\DiscountReferenceEntry;
use Modules\Shared\Billing\Data\InvoiceDraft;
use Modules\Shared\Billing\Data\IssuedInvoice;
use Modules\Shared\Billing\Data\IssuedInvoiceLine;
use Modules\Shared\Billing\Data\PricedInvoice;
use Modules\Shared\Billing\Data\PricedLine;
use Modules\Shared\Billing\Enums\BillingPaymentKind;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\DiscountApprovalStatus;
use Modules\Shared\Billing\Enums\PaymentStatus;
use Modules\Shared\Billing\Events\InvoiceIssued;
use Modules\Shared\Billing\Exceptions\IdempotencyKeyReused;
use Modules\Shared\Billing\Exceptions\InvoiceNoTaken;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Files\Contracts\FileStore;
use Modules\Shared\Files\Models\StoredFile;
use Modules\Shared\Patient\Actions\RegisterPatient;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\TestCatalog\Enums\TestType;
use Spatie\LaravelData\Data;
use Throwable;

/**
 * Saves a priced bill, whichever form made it (`CreateInvoice`, `CreateHealthPackageInvoice`,
 * `CreateCorporateCheckupInvoice`), once the form's own rules have passed:
 *
 * - For each test type with a `process` line on the bill whose module has a handler (Blood Bank), that handler
 *   validates its own fields (`test_type_details`) first and opens its record from the saved bill, given all of that
 *   test type's lines, in the same transaction: the bill and the record exist together or not at all.
 * - The patient is registered first when new. The bill gets the branch's next number (or the vendor's typed one),
 *   each line snapshots its catalog values, the discount policy (if any) its rates, and what was paid is recorded as
 *   the bill's first payment.
 * - The prescription photos are written to the `files` disk in the bill's transaction, once the bill has its number
 *   (their folder is named after it), recorded in `sh_files` and linked in `sh_billing_documents` in the order taken.
 *   If the bill is not saved, every photo already written is deleted again.
 * - Once saved, the patient is texted a confirmation of the bill in the background (`InvoiceIssued`).
 */
final class InvoiceWriter
{
    /** Where prescription photos go on the `files` disk, then `{Y}/{m}/{d}/{invoice no}`. */
    private const string DOCUMENT_DIRECTORY = 'prescription';

    /**
     * @param  iterable<InvoiceTestTypeHandler>  $testTypeHandlers
     */
    public function __construct(
        private readonly RegisterPatient $registerPatient,
        private readonly InvoiceNumber $invoiceNumber,
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
        private readonly iterable $testTypeHandlers,
        private readonly FileStore $files,
    ) {}

    /**
     * The bill this user already saved under the key, or null when the key is new.
     *
     * @throws IdempotencyKeyReused
     */
    public function savedUnderKey(User $actor, string $idempotencyKey): ?Billing
    {
        $billing = Billing::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($billing !== null && $billing->created_by !== $actor->id) {
            throw new IdempotencyKeyReused;
        }

        return $billing === null ? null : $this->showInvoice->get($billing);
    }

    /**
     * @param  array<string, mixed>|null  $testTypeDetails  the form's `test_type_details`
     *
     * @throws IdempotencyKeyReused
     * @throws InvoiceNoTaken
     * @throws ValidationException
     */
    public function write(
        User $actor,
        Branch $branch,
        InvoiceDraft $draft,
        PricedInvoice $priced,
        ?DiscountReferenceEntry $reference,
        ?array $testTypeDetails,
    ): Billing {
        $handlers = $this->handlersFor($priced->recordTestTypes());
        $details = $this->testTypeDetails($handlers, $testTypeDetails);

        /** @var list<StoredFile> $written the photos on the disk so far, deleted again if the bill is not saved */
        $written = [];

        try {
            $billing = DB::transaction(function () use ($actor, $draft, $branch, $priced, $reference, $handlers, $details, &$written): Billing {
                return $this->save($actor, $draft, $branch, $priced, $reference, $handlers, $details, $written);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->discardAll($written);

            return $this->afterUniqueViolation($actor, $draft, $exception);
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
    private function afterUniqueViolation(User $actor, InvoiceDraft $draft, UniqueConstraintViolationException $exception): Billing
    {
        $saved = $this->savedUnderKey($actor, $draft->idempotencyKey);

        if ($saved !== null) {
            return $saved;
        }

        if ($draft->invoiceNo !== null && Billing::withTrashed()->where('invoice_no', $draft->invoiceNo)->exists()) {
            throw new InvoiceNoTaken;
        }

        throw $exception;
    }

    /**
     * @param  list<InvoiceTestTypeHandler>  $handlers
     * @param  array<int, Data|null>  $details  what each handler validated, by its position in `$handlers`
     * @param  list<StoredFile>  $written
     *
     * @throws InvoiceNoTaken
     */
    private function save(
        User $actor,
        InvoiceDraft $draft,
        Branch $branch,
        PricedInvoice $priced,
        ?DiscountReferenceEntry $reference,
        array $handlers,
        array $details,
        array &$written,
    ): Billing {
        if ($draft->invoiceNo !== null && Billing::withTrashed()->where('invoice_no', $draft->invoiceNo)->exists()) {
            throw new InvoiceNoTaken;
        }

        $patient = $draft->patient === null
            ? PatientMaster::query()->findOrFail($draft->patientId)
            : $this->registerPatient->handle($actor, $draft->patient);

        $totals = $priced->totals;

        $billing = Billing::create([
            'invoice_no' => $draft->invoiceNo ?? $this->invoiceNumber->next($branch),
            'idempotency_key' => $draft->idempotencyKey,
            'patient_master_id' => $patient->id,
            'branch_id' => $branch->id,
            'patient_type' => $priced->patientType,
            ...$draft->billingFields,
            'remarks' => $draft->remarks,
            'discount_reference_type' => $reference?->type->morphAlias(),
            'discount_reference_id' => $reference?->id,
            'subtotal_amount' => $totals->subtotalAmount,
            'discount_amount' => $totals->discountAmount,
            'amount' => $totals->amount,
            'paid_amount' => $draft->paidAmount,
            'payment_method' => $draft->paymentMethod,
            'payment_status' => PaymentStatus::for($totals->amount, $draft->paidAmount),
            'status' => BillingStatus::Active,
            'billed_at' => $priced->billedAt,
            'delivery_at' => $priced->deliveryAt,
            'created_by' => $actor->id,
        ]);

        if ($billing->paid_amount > 0) {
            $billing->recordPayment(BillingPaymentKind::Initial, $draft->paymentMethod, $billing->paid_amount, $actor, [
                'provider' => $draft->paymentProvider,
                'transaction_id' => $draft->transactionId,
            ]);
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

        $items = $billing->items()->createMany($lines)->values();
        $billing->referral()->create($draft->referral->toArray());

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

        $documents = $this->storeDocuments($actor, $billing, $draft->documents, $written);

        $this->auditLogger->record(AuditAction::InvoiceCreated, $billing, newValues: [
            ...$billing->only([
                'invoice_no', 'patient_master_id', 'patient_type', 'health_package_id', 'health_package_name',
                'corporate_employee_id', 'corporate_id', 'corporate_name', 'corporate_checkup_group_id', 'hn_card_no',
                'remarks', 'subtotal_amount', 'discount_amount', 'amount', 'paid_amount', 'payment_method', 'payment_status',
                'delivery_at',
            ]),
            'payment_provider' => $draft->paymentProvider,
            'transaction_id' => $draft->transactionId,
            'discount_policy' => $discount === null ? null : [
                'id' => $policy->id,
                'name' => $policy->name,
                'rates' => $policy->rates()->toArray(),
                ...$discount->only(['custom_rate_bp', 'amount', 'reference_type', 'reference_code', 'reference_name', 'approval', 'approval_status']),
            ],
            'items' => $lines,
            'referral' => $draft->referral->toArray(),
            'documents' => array_map(
                fn (StoredFile $file): array => $file->only(['id', 'path', 'mime_type', 'size']),
                $documents,
            ),
        ]);

        $issuedLines = array_map(
            fn (PricedLine $line, int $index): IssuedInvoiceLine => new IssuedInvoiceLine($items[$index]->id, $line->testItemId, $line->quantity),
            $totals->lines,
            array_keys($totals->lines),
        );

        foreach ($handlers as $index => $handler) {
            $testTypes = $handler->testTypes();
            $testTypeLines = array_values(array_filter(
                $issuedLines,
                fn (IssuedInvoiceLine $line): bool => in_array($priced->testTypeOf($line->testItemId), $testTypes, true),
            ));

            $handler->issued($actor, $this->issued($billing, $patient, $testTypeLines), $details[$index]);
        }

        InvoiceIssued::dispatch($billing->id);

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
     * The handlers of the test types that open a record from the bill.
     *
     * @param  list<TestType>  $testTypes
     * @return list<InvoiceTestTypeHandler>
     */
    private function handlersFor(array $testTypes): array
    {
        $handlers = [];

        foreach ($this->testTypeHandlers as $handler) {
            if (array_intersect(array_map(fn (TestType $testType): string => $testType->value, $handler->testTypes()), array_map(fn (TestType $testType): string => $testType->value, $testTypes)) !== []) {
                $handlers[] = $handler;
            }
        }

        return $handlers;
    }

    /**
     * `test_type_details` holds the fields of the modules that open a record from the bill; each handler validates
     * it. A bill whose record-opening items take none (no module handler, as for Imaging, or one that asks for none,
     * as Lab) ignores empty details and refuses filled ones.
     *
     * @param  list<InvoiceTestTypeHandler>  $handlers
     * @param  array<string, mixed>|null  $details
     * @return array<int, Data|null> validated details (null: the handler takes none), by its position in `$handlers`
     *
     * @throws ValidationException
     */
    private function testTypeDetails(array $handlers, ?array $details): array
    {
        $validated = [];

        foreach ($handlers as $index => $handler) {
            try {
                $validated[$index] = $handler->validateDetails($details);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages(collect($exception->errors())
                    ->mapWithKeys(fn (array $messages, string $key): array => ["test_type_details.{$key}" => $messages])
                    ->all());
            }
        }

        if (array_filter($validated) === [] && $details !== null && $details !== []) {
            throw ValidationException::withMessages(['test_type_details' => 'This bill takes no test type details.']);
        }

        return $validated;
    }

    /**
     * @param  list<IssuedInvoiceLine>  $lines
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
            lines: $lines,
        );
    }
}

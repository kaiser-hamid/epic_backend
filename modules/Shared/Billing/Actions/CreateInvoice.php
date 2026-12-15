<?php

namespace Modules\Shared\Billing\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Auth\Exceptions\BranchInactive;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\CreateInvoiceData;
use Modules\Shared\Billing\Data\DiscountReferenceEntry;
use Modules\Shared\Billing\Data\InvoiceDraft;
use Modules\Shared\Billing\Data\InvoiceItemData;
use Modules\Shared\Billing\Data\PricedInvoice;
use Modules\Shared\Billing\Enums\PatientType;
use Modules\Shared\Billing\Enums\PaymentMethod;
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
use Modules\Shared\Billing\Services\CollectionItemsResolver;
use Modules\Shared\Billing\Services\DiscountReferenceDirectory;
use Modules\Shared\Billing\Services\InfantRule;
use Modules\Shared\Billing\Services\InvoicePricer;
use Modules\Shared\Billing\Services\InvoiceWriter;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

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
 * - Resubmitting the same `idempotency_key` returns the bill already saved, so a double click or a retry never
 *   creates a second bill (or a second case, or a second SMS).
 * - What was paid is recorded as the bill's first payment (`Paid` or `Due`), in cash or by Other Payment, which must
 *   pay something and names its provider and transaction id.
 * - The prescription photos (Capture Prescription): 1 to 5; a resubmitted form stores no second set.
 * - Once these checks pass, `InvoiceWriter` saves the bill (with the modules' records, the photos and the patient's
 *   text), as it does a Health Package Entry bill.
 */
final class CreateInvoice
{
    public function __construct(
        private readonly InvoicePricer $pricer,
        private readonly CurrentBranch $currentBranch,
        private readonly IdempotencyGuard $idempotency,
        private readonly DiscountReferenceDirectory $discountReferences,
        private readonly InfantRule $infantRule,
        private readonly CollectionItemsResolver $collectionItems,
        private readonly InvoiceWriter $writer,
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
        $saved = $this->writer->savedUnderKey($actor, $data->idempotencyKey);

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

        if ($data->paymentMethod === PaymentMethod::Other && $data->paidAmount === 0) {
            throw ValidationException::withMessages(['paid_amount' => 'Enter the amount paid by Other Payment.']);
        }

        if ($data->paidAmount < $priced->totals->amount && ! $data->patientType->allowsDue()) {
            throw new DueNotAllowed;
        }

        $reference = $this->discountReference($priced, $data->discountReferenceId);

        return $this->writer->write($actor, $branch, $this->draft($data), $priced, $reference, $data->testTypeDetails);
    }

    /**
     * What the writer saves as sent: the patient, referral, payment, remarks, photos and the patient type's field.
     */
    private function draft(CreateInvoiceData $data): InvoiceDraft
    {
        return new InvoiceDraft(
            idempotencyKey: $data->idempotencyKey,
            invoiceNo: $data->invoiceNo,
            patientId: $data->patientId,
            patient: $data->patient,
            referral: $data->referral,
            paidAmount: $data->paidAmount,
            paymentMethod: $data->paymentMethod,
            paymentProvider: $data->paymentProvider,
            transactionId: $data->transactionId,
            remarks: $data->remarks,
            documents: $data->documents,
            billingFields: $data->patientTypeFields(),
        );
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
}

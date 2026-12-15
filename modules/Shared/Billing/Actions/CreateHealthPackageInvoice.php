<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Auth\Exceptions\BranchInactive;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\CreateHealthPackageInvoiceData;
use Modules\Shared\Billing\Data\InvoiceDraft;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Exceptions\HealthPackageNotBillable;
use Modules\Shared\Billing\Exceptions\IdempotencyKeyReused;
use Modules\Shared\Billing\Exceptions\InvoiceNoTaken;
use Modules\Shared\Billing\Exceptions\PaidAmountExceedsPayable;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\HealthPackage;
use Modules\Shared\Billing\Services\HealthPackageInvoicePricer;
use Modules\Shared\Billing\Services\InvoiceWriter;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Patient\Enums\Gender;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Bills a health package to a patient in the session's branch (Health Package Entry), registering the patient first
 * when they are new.
 *
 * - The package decides the lines, the money and the exams' delivery (`HealthPackageInvoicePricer`): its exams and
 *   its stored needle and tubes at today's rates, paid at the package price exactly, the discount on the exams. The
 *   bill takes the internal patient type Health Package, no discount policy, and names the package
 *   (`health_package_id`, its name kept as it is now in `health_package_name`).
 * - Only a package for the patient's gender (`HealthPackageGender::suits`), active and billable today.
 * - The referral is as on any bill; its staff reference is the marketing staff who sold the package. Prescription
 *   photos are optional. Part of the price may be left due; Other Payment must pay something.
 * - Resubmitting the same `idempotency_key` returns the bill already saved. `InvoiceWriter` saves the bill as it does
 *   a general one (modules' records, photos, the patient's text).
 * - Once saved, Exam Cancel, Post Exam Add and Post Order Discount refuse the bill (`HEALTH_PACKAGE_BILL_LOCKED`).
 */
final class CreateHealthPackageInvoice
{
    public function __construct(
        private readonly HealthPackageInvoicePricer $pricer,
        private readonly CurrentBranch $currentBranch,
        private readonly IdempotencyGuard $idempotency,
        private readonly InvoiceWriter $writer,
    ) {}

    /**
     * @throws BranchInactive
     * @throws IdempotencyKeyReused
     * @throws HealthPackageNotBillable
     * @throws InvoiceNoTaken
     * @throws PaidAmountExceedsPayable
     * @throws ValidationException
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, CreateHealthPackageInvoiceData $data): Billing
    {
        $branch = $this->currentBranch->get() ?? throw new BranchInactive;

        return $this->idempotency->once(
            'sh.billing.health_package.create',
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
     * @throws HealthPackageNotBillable
     * @throws InvoiceNoTaken
     * @throws PaidAmountExceedsPayable
     * @throws ValidationException
     */
    private function create(User $actor, CreateHealthPackageInvoiceData $data, Branch $branch): Billing
    {
        $saved = $this->writer->savedUnderKey($actor, $data->idempotencyKey);

        if ($saved !== null) {
            return $saved;
        }

        $package = HealthPackage::query()->findOrFail($data->healthPackageId);

        if (! $package->gender->suits($this->patientGender($data))) {
            throw ValidationException::withMessages([
                'health_package_id' => "{$package->name} is for {$package->gender->label()} patients only.",
            ]);
        }

        $priced = $this->pricer->price($package, $data->deliveryAt);

        if ($data->paidAmount > $priced->totals->amount) {
            throw new PaidAmountExceedsPayable;
        }

        if ($data->paymentMethod === PaymentMethod::Other && $data->paidAmount === 0) {
            throw ValidationException::withMessages(['paid_amount' => 'Enter the amount paid by Other Payment.']);
        }

        return $this->writer->write($actor, $branch, $this->draft($data, $package), $priced, null, $data->testTypeDetails);
    }

    /**
     * The gender of the patient being billed: as typed for a new patient, else as recorded.
     */
    private function patientGender(CreateHealthPackageInvoiceData $data): ?Gender
    {
        return $data->patient !== null
            ? $data->patient->gender
            : PatientMaster::query()->findOrFail($data->patientId)->gender;
    }

    private function draft(CreateHealthPackageInvoiceData $data, HealthPackage $package): InvoiceDraft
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
            billingFields: [
                'health_package_id' => $package->id,
                'health_package_name' => $package->name,
            ],
        );
    }
}

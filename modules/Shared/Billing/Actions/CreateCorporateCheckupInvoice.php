<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Auth\Exceptions\BranchInactive;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\CreateCorporateCheckupInvoiceData;
use Modules\Shared\Billing\Data\InvoiceDraft;
use Modules\Shared\Billing\Enums\PaymentMethod;
use Modules\Shared\Billing\Exceptions\CorporateCheckupAlreadyTaken;
use Modules\Shared\Billing\Exceptions\CorporateCheckupNotBillable;
use Modules\Shared\Billing\Exceptions\HealthPackageNotBillable;
use Modules\Shared\Billing\Exceptions\IdempotencyKeyReused;
use Modules\Shared\Billing\Exceptions\InvoiceNoTaken;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\CorporateEmployee;
use Modules\Shared\Billing\Services\HealthPackageInvoicePricer;
use Modules\Shared\Billing\Services\InvoiceWriter;
use Modules\Shared\Branch\Contracts\CurrentBranch;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Patient\Data\RegisterPatientData;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Bills a corporate employee's pre-health checkup in the session's branch (Corp. Pre-health Entry).
 *
 * - The patient is the employee as Marketing keeps them, with their company's address: the cashier changes nothing.
 *   Their first bill registers them as a patient (`patient_id` on the employee); a later bill (after a cancel) reuses
 *   that patient while their details are unchanged.
 * - The employee's exam group decides the lines and the money, priced like a health package
 *   (`HealthPackageInvoicePricer::priceGroup()`): its exams and stored needle and tubes at today's rates, charged at the
 *   group's price exactly, the discount on the exams. The bill takes the internal patient type Corporate Checkup, no
 *   discount policy, and names the employee, their company (its name kept as it is now in `corporate_name`) and group.
 * - Nothing is paid: the whole bill is left due for the company to settle; Due Collection refuses it.
 * - One checkup per employee (`CORPORATE_CHECKUP_ALREADY_TAKEN`): a live bill blocks another, a cancelled one does not.
 *   The partial unique index on `sh_billing.corporate_employee_id` stops two bills saved at once.
 * - Refused (`CORPORATE_CHECKUP_NOT_BILLABLE`) when the employee, their company or group is inactive, or the group
 *   can't be billed today.
 * - The referral is Self or a doctor; there is no marketing staff reference. Prescription photos are optional.
 * - Resubmitting the same `idempotency_key` returns the bill already saved. Once saved, Exam Cancel, Post Exam Add and
 *   Post Order Discount refuse the bill (`CORPORATE_CHECKUP_BILL_LOCKED`).
 */
final class CreateCorporateCheckupInvoice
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
     * @throws CorporateCheckupAlreadyTaken
     * @throws CorporateCheckupNotBillable
     * @throws InvoiceNoTaken
     * @throws ValidationException
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, CreateCorporateCheckupInvoiceData $data): Billing
    {
        $branch = $this->currentBranch->get() ?? throw new BranchInactive;

        return $this->idempotency->once(
            'sh.billing.corporate_checkup.create',
            $actor->id,
            $data->idempotencyKey,
            // A retry uploads the same photos again as other temporary files: not a change of details.
            Arr::except($data->toArray(), ['idempotency_key', 'documents']),
            fn (): Billing => $this->create($actor, $data, $branch),
        );
    }

    /**
     * @throws IdempotencyKeyReused
     * @throws CorporateCheckupAlreadyTaken
     * @throws CorporateCheckupNotBillable
     * @throws InvoiceNoTaken
     * @throws ValidationException
     */
    private function create(User $actor, CreateCorporateCheckupInvoiceData $data, Branch $branch): Billing
    {
        $saved = $this->writer->savedUnderKey($actor, $data->idempotencyKey);

        if ($saved !== null) {
            return $saved;
        }

        $employee = CorporateEmployee::query()
            ->with(['corporate', 'group.items.testItem.department', 'patient'])
            ->find($data->corporateEmployeeId)
            ?? throw ValidationException::withMessages(['corporate_employee_id' => 'Choose an employee of the company.']);

        $this->ensureNotTaken($employee);
        $this->ensureEligible($employee);

        try {
            $priced = $this->pricer->priceGroup($employee->group, $data->deliveryAt);
        } catch (HealthPackageNotBillable $exception) {
            throw new CorporateCheckupNotBillable($exception->getMessage());
        }

        try {
            $billing = $this->writer->write($actor, $branch, $this->draft($data, $employee), $priced, null, $data->testTypeDetails);
        } catch (UniqueConstraintViolationException $exception) {
            // Another bill for the employee was saved meanwhile.
            $this->ensureNotTaken($employee);

            throw $exception;
        }

        if ($employee->patient_id !== $billing->patient_master_id) {
            $employee->forceFill(['patient_id' => $billing->patient_master_id])->saveQuietly();
        }

        return $billing;
    }

    /**
     * @throws CorporateCheckupAlreadyTaken
     */
    private function ensureNotTaken(CorporateEmployee $employee): void
    {
        $bill = $employee->checkupBill()->first();

        if ($bill !== null) {
            throw new CorporateCheckupAlreadyTaken($bill->invoice_no);
        }
    }

    /**
     * @throws CorporateCheckupNotBillable
     */
    private function ensureEligible(CorporateEmployee $employee): void
    {
        $corporate = $employee->corporate;

        $reason = match (true) {
            ! $employee->is_active => "{$employee->name} is inactive on {$corporate->name}'s checkup list.",
            $corporate->trashed() || ! $corporate->is_active => "{$corporate->name} is inactive.",
            ! $corporate->scope->offersCheckup() => "{$corporate->name} no longer offers the pre-health checkup.",
            default => null,
        };

        if ($reason !== null) {
            throw new CorporateCheckupNotBillable($reason);
        }
    }

    private function draft(CreateCorporateCheckupInvoiceData $data, CorporateEmployee $employee): InvoiceDraft
    {
        $patient = $employee->patient;

        return new InvoiceDraft(
            idempotencyKey: $data->idempotencyKey,
            invoiceNo: $data->invoiceNo,
            patientId: $patient?->id,
            patient: $patient === null ? $this->patient($employee) : null,
            referral: $data->referral,
            paidAmount: 0,
            paymentMethod: PaymentMethod::Cash,
            paymentProvider: null,
            transactionId: null,
            remarks: $data->remarks,
            documents: $data->documents,
            billingFields: [
                'corporate_employee_id' => $employee->id,
                'corporate_id' => $employee->corporate_id,
                'corporate_name' => $employee->corporate->name,
                'corporate_checkup_group_id' => $employee->corporate_checkup_group_id,
            ],
        );
    }

    /**
     * The employee as a patient to register: their details, their company's address.
     */
    private function patient(CorporateEmployee $employee): RegisterPatientData
    {
        return new RegisterPatientData(
            name: $employee->name,
            ageYears: $employee->age_years,
            address: $employee->corporate->address,
            dateOfBirth: $employee->date_of_birth,
            gender: $employee->gender,
            bloodGroup: $employee->blood_group,
            phone: $employee->phone,
            nationalId: $employee->national_id,
        );
    }
}

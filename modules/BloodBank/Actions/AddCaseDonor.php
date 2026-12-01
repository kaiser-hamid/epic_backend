<?php

namespace Modules\BloodBank\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\BloodBank\Data\AddCaseDonorData;
use Modules\BloodBank\Data\CaseView;
use Modules\BloodBank\Enums\BloodBankAuditAction;
use Modules\BloodBank\Enums\CaseDonorSource;
use Modules\BloodBank\Enums\CaseDonorStatus;
use Modules\BloodBank\Enums\CaseStatus;
use Modules\BloodBank\Exceptions\CaseNotOpen;
use Modules\BloodBank\Exceptions\CaseTakesNoDonors;
use Modules\BloodBank\Exceptions\DonorAlreadyInCase;
use Modules\BloodBank\Exceptions\InvoiceLinkedToOtherCase;
use Modules\BloodBank\Exceptions\InvoiceNotActive;
use Modules\BloodBank\Exceptions\InvoiceNotFound;
use Modules\BloodBank\Exceptions\InvoiceNotInBranch;
use Modules\BloodBank\Exceptions\InvoicePatientMismatch;
use Modules\BloodBank\Models\CaseDonor;
use Modules\BloodBank\Models\PatientCase;
use Modules\BloodBank\Queries\ShowCase;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Contracts\InvoiceDirectory;
use Modules\Shared\Billing\Data\InvoiceSummary;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Adds a donor to an open case. Every donor references a bill already saved in billing (the case's own bill or
 * another one, e.g. an additional donor charge billed on New Bill Entry); Blood Bank never bills here and does
 * not look at what the bill contains. The bill must be an active bill of the case's branch, for the case's
 * patient, and not belong to another case. Registering a new donor and the case donor row are one transaction.
 *
 * Each Add donor form carries an idempotency key (kept on the case donor row): a double click or resubmission
 * returns the case with the donor already added instead of registering the donor twice.
 */
final class AddCaseDonor
{
    public function __construct(
        private readonly InvoiceDirectory $invoices,
        private readonly RegisterDonor $registerDonor,
        private readonly AuditLogger $auditLogger,
        private readonly ShowCase $showCase,
        private readonly IdempotencyGuard $idempotency,
    ) {}

    /**
     * @throws CaseNotOpen
     * @throws CaseTakesNoDonors
     * @throws DonorAlreadyInCase
     * @throws InvoiceNotFound
     * @throws InvoiceNotInBranch
     * @throws InvoiceNotActive
     * @throws InvoicePatientMismatch
     * @throws InvoiceLinkedToOtherCase
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, PatientCase $case, AddCaseDonorData $data): CaseView
    {
        return $this->idempotency->once(
            'bb.case.donor_add',
            $actor->id,
            $data->idempotencyKey,
            ['case_id' => $case->id, ...Arr::except($data->toArray(), 'idempotency_key')],
            fn (): CaseView => $this->add($actor, $case, $data),
        );
    }

    /**
     * Runs once per form at a time (see IdempotencyGuard); a resubmitted form finds its donor already added.
     *
     * @throws CaseNotOpen
     * @throws CaseTakesNoDonors
     * @throws DonorAlreadyInCase
     * @throws InvoiceNotFound
     * @throws InvoiceNotInBranch
     * @throws InvoiceNotActive
     * @throws InvoicePatientMismatch
     * @throws InvoiceLinkedToOtherCase
     * @throws IdempotencyKeyMismatch
     */
    private function add(User $actor, PatientCase $case, AddCaseDonorData $data): CaseView
    {
        $saved = $this->savedUnderKey($case, $data->idempotencyKey);

        if ($saved !== null) {
            return $saved;
        }

        try {
            $case = DB::transaction(fn (): PatientCase => $this->save($actor, $case, $data));
        } catch (UniqueConstraintViolationException $exception) {
            return $this->savedUnderKey($case, $data->idempotencyKey) ?? throw $exception;
        }

        return $this->showCase->get($case);
    }

    /**
     * The case as it is now when a donor was already added under the key, or null when the key is new.
     *
     * @throws IdempotencyKeyMismatch when the key was used on another case
     */
    private function savedUnderKey(PatientCase $case, string $idempotencyKey): ?CaseView
    {
        $caseId = CaseDonor::query()->where('idempotency_key', $idempotencyKey)->value('case_id');

        if ($caseId === null) {
            return null;
        }

        if ((int) $caseId !== $case->id) {
            throw new IdempotencyKeyMismatch;
        }

        return $this->showCase->get($case->refresh());
    }

    /**
     * @throws CaseNotOpen
     * @throws CaseTakesNoDonors
     * @throws DonorAlreadyInCase
     * @throws InvoiceNotFound
     * @throws InvoiceNotInBranch
     * @throws InvoiceNotActive
     * @throws InvoicePatientMismatch
     * @throws InvoiceLinkedToOtherCase
     */
    private function save(User $actor, PatientCase $case, AddCaseDonorData $data): PatientCase
    {
        $case = PatientCase::query()->lockForUpdate()->findOrFail($case->id);

        if ($case->status !== CaseStatus::Open) {
            throw new CaseNotOpen;
        }

        if ($case->service->isProcedure()) {
            throw new CaseTakesNoDonors;
        }

        if ($data->donorId !== null && $case->caseDonors()->where('source', CaseDonorSource::Donor)->where('donor_id', $data->donorId)->exists()) {
            throw new DonorAlreadyInCase;
        }

        $invoice = $this->invoiceFor($case, $data->invoiceNo);

        $donorId = $data->donor === null ? $data->donorId : $this->registerDonor->handle($actor, $data->donor)->id;

        $caseDonor = $case->caseDonors()->create([
            'donor_id' => $donorId,
            'billing_id' => $invoice->id,
            'sequence_no' => (int) $case->caseDonors()->max('sequence_no') + 1,
            'status' => CaseDonorStatus::Registered,
            'idempotency_key' => $data->idempotencyKey,
        ]);

        $this->auditLogger->record(BloodBankAuditAction::CaseDonorAdded, $case, newValues: [
            'case_no' => $case->case_no,
            'case_donor_id' => $caseDonor->id,
            'donor_id' => $donorId,
            'sequence_no' => $caseDonor->sequence_no,
            'billing_id' => $invoice->id,
            'invoice_no' => $invoice->invoiceNo,
        ]);

        return $case;
    }

    /**
     * @throws InvoiceNotFound
     * @throws InvoiceNotInBranch
     * @throws InvoiceNotActive
     * @throws InvoicePatientMismatch
     * @throws InvoiceLinkedToOtherCase
     */
    private function invoiceFor(PatientCase $case, string $invoiceNo): InvoiceSummary
    {
        $invoice = $this->invoices->findByInvoiceNo($invoiceNo) ?? throw new InvoiceNotFound;

        if ($invoice->branchId !== $case->branch_id) {
            throw new InvoiceNotInBranch;
        }

        if ($invoice->status !== BillingStatus::Active) {
            throw new InvoiceNotActive;
        }

        if ($invoice->patientId !== $case->patient_master_id) {
            throw new InvoicePatientMismatch;
        }

        if (PatientCase::query()->whereKeyNot($case->id)->billedBy($invoice->id)->exists()) {
            throw new InvoiceLinkedToOtherCase;
        }

        return $invoice;
    }
}

<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\ChangeInvoiceReferralData;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Exceptions\InvoiceIsCancelled;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingReferral;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Modules\Shared\Doctor\Models\Doctor;

/**
 * Post Order Referral Change: changes an issued bill's referring doctor (or marks it self referral) and its second
 * doctor, with a reason. Nothing else on the bill changes: not its price, the referral remark or the marketing staff
 * reference. A doctor newly put on the bill must be active; the bill's own may stay. Only what changed is saved: a
 * save that changes something adds one `referral_changed` row to the bill's history (doctors before and after, with
 * their code and name) and one audit entry; one that changes nothing writes neither. A cancelled bill can't be
 * changed.
 */
final class ChangeInvoiceReferral
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
    ) {}

    /**
     * @throws InvoiceIsCancelled
     * @throws ValidationException when a doctor newly put on the bill is inactive or deleted
     */
    public function handle(User $actor, Billing $billing, ChangeInvoiceReferralData $data): Billing
    {
        DB::transaction(fn () => $this->change($actor, $billing->id, $data));

        return $this->showInvoice->withHistory($billing->refresh());
    }

    /**
     * @throws InvoiceIsCancelled
     * @throws ValidationException
     */
    private function change(User $actor, int $billingId, ChangeInvoiceReferralData $data): void
    {
        $billing = Billing::query()->lockForUpdate()->findOrFail($billingId);

        if ($billing->status === BillingStatus::Cancelled) {
            throw new InvoiceIsCancelled;
        }

        $referral = BillingReferral::query()->where('billing_id', $billingId)->lockForUpdate()->firstOrFail();
        $next = [
            'is_self_referral' => $data->isSelfReferral,
            'doctor_id' => $data->isSelfReferral ? null : $data->doctorId,
            'second_doctor_id' => $data->secondDoctorId,
        ];
        $current = [
            'is_self_referral' => $referral->is_self_referral,
            'doctor_id' => $referral->doctor_id,
            'second_doctor_id' => $referral->second_doctor_id,
        ];

        if ($next === $current) {
            return;
        }

        $this->ensureNewDoctorsActive($current, $next);

        $old = $this->describe($current);
        $new = $this->describe($next);
        $referral->update($next);

        $billing->changes()->create([
            'branch_id' => $billing->branch_id,
            'kind' => InvoiceChangeKind::ReferralChanged,
            'reason' => trim($data->reason),
            'details' => ['old' => $old, 'new' => $new],
            'created_by' => $actor->id,
        ]);

        $this->auditLogger->record(AuditAction::InvoiceReferralChanged, $billing, $current, $next, $actor);
    }

    /**
     * @param  array{is_self_referral: bool, doctor_id: int|null, second_doctor_id: int|null}  $current
     * @param  array{is_self_referral: bool, doctor_id: int|null, second_doctor_id: int|null}  $next
     *
     * @throws ValidationException
     */
    private function ensureNewDoctorsActive(array $current, array $next): void
    {
        $messages = [];

        foreach (['doctor_id', 'second_doctor_id'] as $field) {
            $id = $next[$field];
            $isNew = $id !== null && ! in_array($id, [$current['doctor_id'], $current['second_doctor_id']], true);

            if ($isNew && ! Doctor::query()->whereKey($id)->where('is_active', true)->exists()) {
                $messages[$field] = 'This doctor is not active.';
            }
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * The referral as the history shows it: self referral, and each doctor's id, code and name.
     *
     * @param  array{is_self_referral: bool, doctor_id: int|null, second_doctor_id: int|null}  $referral
     * @return array{is_self_referral: bool, doctor: array{id: int, code: string, name: string}|null, second_doctor: array{id: int, code: string, name: string}|null}
     */
    private function describe(array $referral): array
    {
        return [
            'is_self_referral' => $referral['is_self_referral'],
            'doctor' => $this->doctor($referral['doctor_id']),
            'second_doctor' => $this->doctor($referral['second_doctor_id']),
        ];
    }

    /**
     * @return array{id: int, code: string, name: string}|null
     */
    private function doctor(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }

        $doctor = Doctor::withTrashed()->findOrFail($id);

        return ['id' => $doctor->id, 'code' => $doctor->code, 'name' => $doctor->name];
    }
}

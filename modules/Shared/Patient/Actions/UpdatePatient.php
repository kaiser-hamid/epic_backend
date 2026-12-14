<?php

namespace Modules\Shared\Patient\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Patient\Data\RegisterPatientData;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Patient\Services\PatientAge;

/**
 * Patient Demography Modification: corrects a patient's details (title, name, address, age and date of birth,
 * gender, marital status, blood group, phone, national id). The patient no never changes. Age and date of birth stay
 * consistent (`PatientAge`). Only the patient record changes: bills store the patient id only, so a later print of an
 * earlier bill shows the corrected details. A save that changes something writes one audit entry with the old and new
 * values of the fields it changed; one that changes nothing writes none.
 */
final class UpdatePatient
{
    public function __construct(
        private readonly PatientAge $patientAge,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $actor, PatientMaster $patient, RegisterPatientData $data): PatientMaster
    {
        return DB::transaction(function () use ($actor, $patient, $data): PatientMaster {
            $patient = PatientMaster::query()->lockForUpdate()->findOrFail($patient->id);
            $before = $this->snapshot($patient);

            $patient->fill([
                'title' => $data->title,
                'name' => trim($data->name),
                'address' => $this->clean($data->address),
                ...$this->patientAge->resolve($data->dateOfBirth, $data->ageYears, $data->ageMonths, $data->ageDays),
                'gender' => $data->gender,
                'marital_status' => $data->maritalStatus,
                'blood_group' => $data->bloodGroup,
                'phone' => $this->clean($data->phone),
                'national_id' => $this->clean($data->nationalId),
            ]);

            $after = $this->snapshot($patient);
            $changed = array_keys(array_diff_assoc(array_map('serialize', $after), array_map('serialize', $before)));

            if ($changed === []) {
                return $patient->refresh();
            }

            $patient->save();
            $this->auditLogger->record(
                AuditAction::PatientUpdated,
                $patient,
                array_intersect_key($before, array_flip($changed)),
                array_intersect_key($after, array_flip($changed)),
                $actor,
            );

            return $patient;
        });
    }

    /**
     * The editable fields as plain values (enums by value, the date of birth as `Y-m-d`), to compare and to audit.
     *
     * @return array<string, int|string|null>
     */
    private function snapshot(PatientMaster $patient): array
    {
        return [
            'title' => $patient->title?->value,
            'name' => $patient->name,
            'address' => $patient->address,
            'age_years' => $patient->age_years,
            'age_months' => $patient->age_months,
            'age_days' => $patient->age_days,
            'date_of_birth' => $patient->date_of_birth?->toDateString(),
            'gender' => $patient->gender?->value,
            'marital_status' => $patient->marital_status?->value,
            'blood_group' => $patient->blood_group?->value,
            'phone' => $patient->phone,
            'national_id' => $patient->national_id,
        ];
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}

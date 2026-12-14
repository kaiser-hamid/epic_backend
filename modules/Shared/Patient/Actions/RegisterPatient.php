<?php

namespace Modules\Shared\Patient\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Patient\Data\RegisterPatientData;
use Modules\Shared\Patient\Models\PatientMaster;
use Modules\Shared\Patient\Services\PatientAge;
use Modules\Shared\Patient\Services\PatientNumber;

/**
 * Registers a patient in the shared patient master, visible from every branch.
 */
final class RegisterPatient
{
    public function __construct(
        private readonly PatientNumber $patientNumber,
        private readonly PatientAge $patientAge,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $actor, RegisterPatientData $data): PatientMaster
    {
        return DB::transaction(function () use ($actor, $data): PatientMaster {
            $patient = PatientMaster::create([
                'patient_no' => $this->patientNumber->next(),
                'title' => $data->title,
                'name' => $data->name,
                'address' => $data->address,
                ...$this->patientAge->resolve($data->dateOfBirth, $data->ageYears, $data->ageMonths, $data->ageDays),
                'gender' => $data->gender,
                'marital_status' => $data->maritalStatus,
                'blood_group' => $data->bloodGroup,
                'phone' => $data->phone,
                'national_id' => $data->nationalId,
                'created_by' => $actor->id,
            ]);

            $this->auditLogger->record(AuditAction::PatientRegistered, $patient, newValues: $patient->only([
                'patient_no', 'name', 'age_years', 'date_of_birth', 'gender', 'phone', 'national_id',
            ]));

            return $patient;
        });
    }
}

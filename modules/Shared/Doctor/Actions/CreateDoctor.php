<?php

namespace Modules\Shared\Doctor\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Doctor\Data\CreateDoctorData;
use Modules\Shared\Doctor\Models\Doctor;
use Modules\Shared\Doctor\Models\DoctorDepartment;
use Modules\Shared\Doctor\Services\DoctorCode;

/**
 * Adds an active referring doctor, shared by every branch, with a code generated from its department. It can
 * be picked on a bill straight away.
 */
final class CreateDoctor
{
    public function __construct(
        private readonly DoctorCode $doctorCode,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $actor, CreateDoctorData $data): Doctor
    {
        return DB::transaction(function () use ($actor, $data): Doctor {
            $department = DoctorDepartment::query()->findOrFail($data->departmentId);

            $doctor = Doctor::create([
                'code' => $this->doctorCode->next($department),
                'department_id' => $department->id,
                'name' => $data->name,
                'degree' => $data->degree,
                'address' => $data->address,
                'phone' => $data->phone,
                'is_active' => true,
                'created_by' => $actor->id,
            ]);

            $this->auditLogger->record(AuditAction::DoctorCreated, $doctor, newValues: $doctor->only([
                'code', 'department_id', 'name', 'degree', 'address', 'phone',
            ]));

            return $doctor;
        });
    }
}

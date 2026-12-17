<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Billing\Data\DiscountReferenceData;
use Modules\Shared\Billing\Enums\DiscountReferenceType;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\DirectorShareholder;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\SisterConcern;
use Modules\Shared\Billing\Models\SpecialDoctorWard;
use Modules\Shared\Billing\Models\Vendor;
use Modules\Shared\Billing\Services\DiscountReferenceAttributes;

/**
 * Edits an entry of a Config > Marketing list, its status included: a deactivated entry can no longer be picked on a
 * bill. The code never changes. Bills already saved keep the code and name they were billed with. A corporate with
 * checkup groups or employees keeps offering the pre-health checkup (its scope can't drop it).
 */
final class UpdateDiscountReference
{
    public function __construct(
        private readonly DiscountReferenceAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(
        DiscountReferenceType $list,
        Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard $record,
        DiscountReferenceData $data,
    ): Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard {
        return DB::transaction(function () use ($list, $record, $data): Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard {
            $record->fill($this->attributes->columns($list, $data));
            $this->ensureCheckupKept($record);
            $changes = $record->getDirty();

            if ($changes !== []) {
                $original = Arr::only($record->getOriginal(), array_keys($changes));
                $record->save();
                $this->auditLogger->record(AuditAction::DiscountReferenceUpdated, $record, $original, $record->only(array_keys($changes)));
            }

            return $record;
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureCheckupKept(Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard $record): void
    {
        if (! $record instanceof Corporate || ! $record->isDirty('scope') || $record->scope->offersCheckup()) {
            return;
        }

        if ($record->hasCheckupRecords()) {
            throw ValidationException::withMessages([
                'scope' => 'This corporate has checkup groups or employees, so it must keep the pre-health checkup.',
            ]);
        }
    }
}

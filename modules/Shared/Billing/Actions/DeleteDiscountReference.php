<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Billing\Exceptions\DiscountReferenceInUse;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\DirectorShareholder;
use Modules\Shared\Billing\Models\Lab;
use Modules\Shared\Billing\Models\SisterConcern;
use Modules\Shared\Billing\Models\SpecialDoctorWard;
use Modules\Shared\Billing\Models\Vendor;

/**
 * Soft-deletes an entry of a Config > Marketing list that no bill names; its code stays taken. An entry on a bill is
 * kept for the discount reports and can only be deactivated, as is a corporate with checkup groups or employees.
 */
final class DeleteDiscountReference
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @throws DiscountReferenceInUse
     */
    public function handle(Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard $record): void
    {
        DB::transaction(function () use ($record): void {
            if ($record->discountedBills()->exists()) {
                throw new DiscountReferenceInUse;
            }

            if ($record instanceof Corporate && $record->hasCheckupRecords()) {
                throw new DiscountReferenceInUse('This corporate has checkup groups or employees and cannot be deleted. Deactivate it instead.');
            }

            $record->delete();

            $this->auditLogger->record(AuditAction::DiscountReferenceDeleted, $record, $record->only(['code', 'name']));
        });
    }
}

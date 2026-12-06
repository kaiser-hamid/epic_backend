<?php

namespace Modules\Shared\Billing\Actions;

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
use Modules\Shared\Billing\Services\DiscountReferenceCode;

/**
 * Adds an entry to a Config > Marketing list with the next code of the list (`COR0001`, `DiscountReferenceCode`). An
 * active entry can be picked on a bill straight away.
 */
final class CreateDiscountReference
{
    public function __construct(
        private readonly DiscountReferenceAttributes $attributes,
        private readonly DiscountReferenceCode $code,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(DiscountReferenceType $list, DiscountReferenceData $data): Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard
    {
        return DB::transaction(function () use ($list, $data): Corporate|Lab|Vendor|SisterConcern|DirectorShareholder|SpecialDoctorWard {
            $columns = ['code' => $this->code->next($list), ...$this->attributes->columns($list, $data)];
            $record = $list->listModelClass()::query()->create($columns);

            $this->auditLogger->record(AuditAction::DiscountReferenceCreated, $record, newValues: $record->only(array_keys($columns)));

            return $record->setAttribute('discounted_bills_exists', false);
        });
    }
}

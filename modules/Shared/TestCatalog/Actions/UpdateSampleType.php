<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\SampleTypeData;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Services\SampleTypeAttributes;

/**
 * Edits a sample type, its status included. A deactivated sample type can no longer be picked for an exam (exams already set keep it). The code never changes.
 */
final class UpdateSampleType
{
    public function __construct(
        private readonly SampleTypeAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(SampleType $sampleType, SampleTypeData $data): SampleType
    {
        return DB::transaction(function () use ($sampleType, $data): SampleType {
            $this->attributes->fill($sampleType, $data);
            $changes = $sampleType->getDirty();

            if ($changes !== []) {
                $original = Arr::only($sampleType->getOriginal(), array_keys($changes));
                $sampleType->save();
                $this->auditLogger->record(AuditAction::SampleTypeUpdated, $sampleType, $original, $sampleType->only(array_keys($changes)));
            }

            return $sampleType->loadCount('testItems');
        });
    }
}

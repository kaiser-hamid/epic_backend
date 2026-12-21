<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\SampleTypeData;
use Modules\Shared\TestCatalog\Exceptions\MasterCodesExhausted;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Services\SampleTypeAttributes;

/**
 * Adds a sample type (Diagnostic System > Configuration > Sample Types). Exams can be given it while it is active.
 */
final class CreateSampleType
{
    public function __construct(
        private readonly SampleTypeAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     * @throws MasterCodesExhausted
     */
    public function handle(SampleTypeData $data): SampleType
    {
        return DB::transaction(function () use ($data): SampleType {
            $sampleType = new SampleType;
            $this->attributes->fill($sampleType, $data);
            $sampleType->save();

            $this->auditLogger->record(AuditAction::SampleTypeCreated, $sampleType, newValues: $sampleType->getAttributes());

            return $sampleType->loadCount('testItems');
        });
    }
}

<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\CollectionTimeData;
use Modules\Shared\TestCatalog\Models\CollectionTime;
use Modules\Shared\TestCatalog\Services\CollectionTimeAttributes;

/**
 * Adds a collection time (Diagnostic System > Configuration > Collection Times). Exams and sample collections can be drawn at it while it is active.
 */
final class CreateCollectionTime
{
    public function __construct(
        private readonly CollectionTimeAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(CollectionTimeData $data): CollectionTime
    {
        return DB::transaction(function () use ($data): CollectionTime {
            $collectionTime = new CollectionTime;
            $this->attributes->fill($collectionTime, $data);
            $collectionTime->save();

            $this->auditLogger->record(AuditAction::CollectionTimeCreated, $collectionTime, newValues: $collectionTime->getAttributes());

            return $collectionTime;
        });
    }
}

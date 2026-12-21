<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\ReportGroupData;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Modules\Shared\TestCatalog\Services\ReportGroupAttributes;

/**
 * Edits a report group, its status included. A deactivated report group can no longer be picked for an exam (exams already in it keep it). Pages already made keep their header.
 */
final class UpdateReportGroup
{
    public function __construct(
        private readonly ReportGroupAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(ReportGroup $reportGroup, ReportGroupData $data): ReportGroup
    {
        return DB::transaction(function () use ($reportGroup, $data): ReportGroup {
            $this->attributes->fill($reportGroup, $data);
            $changes = $reportGroup->getDirty();

            if ($changes !== []) {
                $original = Arr::only($reportGroup->getOriginal(), array_keys($changes));
                $reportGroup->save();
                $this->auditLogger->record(AuditAction::ReportGroupUpdated, $reportGroup, $original, $reportGroup->only(array_keys($changes)));
            }

            return $reportGroup->loadCount('testItems');
        });
    }
}

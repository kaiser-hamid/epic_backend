<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\TestCatalog\Data\ReportGroupData;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Modules\Shared\TestCatalog\Services\ReportGroupAttributes;

/**
 * Adds a report group (Diagnostic System > Configuration > Report Groups). Group Report exams can be put in it while it is active.
 */
final class CreateReportGroup
{
    public function __construct(
        private readonly ReportGroupAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(ReportGroupData $data): ReportGroup
    {
        return DB::transaction(function () use ($data): ReportGroup {
            $reportGroup = new ReportGroup;
            $this->attributes->fill($reportGroup, $data);
            $reportGroup->save();

            $this->auditLogger->record(AuditAction::ReportGroupCreated, $reportGroup, newValues: $reportGroup->getAttributes());

            return $reportGroup->loadCount('testItems');
        });
    }
}

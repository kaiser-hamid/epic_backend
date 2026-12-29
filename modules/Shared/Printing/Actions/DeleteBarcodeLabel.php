<?php

namespace Modules\Shared\Printing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Printing\Exceptions\BarcodeLabelInUse;
use Modules\Shared\Printing\Models\BarcodeLabel;

/**
 * Soft-deletes a design the application does not print; its code stays taken.
 */
final class DeleteBarcodeLabel
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @throws BarcodeLabelInUse
     */
    public function handle(BarcodeLabel $barcodeLabel): void
    {
        if ($barcodeLabel->isPrintedByApplication()) {
            throw new BarcodeLabelInUse;
        }

        DB::transaction(function () use ($barcodeLabel): void {
            $barcodeLabel->delete();

            $this->auditLogger->record(AuditAction::BarcodeLabelDeleted, $barcodeLabel, $barcodeLabel->only(['code', 'name', 'type', 'ezpx']));
        });
    }
}

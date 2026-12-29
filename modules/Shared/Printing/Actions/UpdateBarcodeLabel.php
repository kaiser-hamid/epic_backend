<?php

namespace Modules\Shared\Printing\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Printing\Data\BarcodeLabelData;
use Modules\Shared\Printing\Models\BarcodeLabel;
use Modules\Shared\Printing\Services\BarcodeLabelAttributes;

/**
 * Edits a barcode or label design; the next print uses it. The audit log keeps the old design.
 */
final class UpdateBarcodeLabel
{
    public function __construct(
        private readonly BarcodeLabelAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(BarcodeLabel $barcodeLabel, BarcodeLabelData $data): BarcodeLabel
    {
        return DB::transaction(function () use ($barcodeLabel, $data): BarcodeLabel {
            $this->attributes->fill($barcodeLabel, $data);
            $changes = $barcodeLabel->getDirty();

            if ($changes !== []) {
                $original = Arr::only($barcodeLabel->getOriginal(), array_keys($changes));
                $barcodeLabel->save();
                $this->auditLogger->record(AuditAction::BarcodeLabelUpdated, $barcodeLabel, $original, $barcodeLabel->only(array_keys($changes)));
            }

            return $barcodeLabel;
        });
    }
}

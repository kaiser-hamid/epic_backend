<?php

namespace Modules\Shared\Printing\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Printing\Data\BarcodeLabelData;
use Modules\Shared\Printing\Models\BarcodeLabel;
use Modules\Shared\Printing\Services\BarcodeLabelAttributes;

/**
 * Adds a barcode or label design. It prints nothing until the application uses its code (`LabelCode`).
 */
final class CreateBarcodeLabel
{
    public function __construct(
        private readonly BarcodeLabelAttributes $attributes,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(BarcodeLabelData $data): BarcodeLabel
    {
        return DB::transaction(function () use ($data): BarcodeLabel {
            $barcodeLabel = new BarcodeLabel;
            $this->attributes->fill($barcodeLabel, $data);
            $barcodeLabel->save();

            $this->auditLogger->record(AuditAction::BarcodeLabelCreated, $barcodeLabel, newValues: $barcodeLabel->getAttributes());

            return $barcodeLabel;
        });
    }
}

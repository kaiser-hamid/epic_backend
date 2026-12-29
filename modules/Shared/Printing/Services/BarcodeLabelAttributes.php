<?php

namespace Modules\Shared\Printing\Services;

use Illuminate\Validation\ValidationException;
use Modules\Shared\Printing\Data\BarcodeLabelData;
use Modules\Shared\Printing\Models\BarcodeLabel;

/**
 * Checks a barcode label form, then fills the design (new or existing): the code is unique (deleted designs keep
 * theirs) and cannot change on a design the application prints.
 */
final class BarcodeLabelAttributes
{
    /**
     * @throws ValidationException
     */
    public function fill(BarcodeLabel $barcodeLabel, BarcodeLabelData $data): void
    {
        if ($barcodeLabel->exists && $barcodeLabel->code !== $data->code && $barcodeLabel->isPrintedByApplication()) {
            throw ValidationException::withMessages(['code' => 'This design is used for printing, so its code cannot change.']);
        }

        $codeTaken = BarcodeLabel::withTrashed()
            ->where('code', $data->code)
            ->when($barcodeLabel->exists, fn ($query) => $query->whereKeyNot($barcodeLabel->id))
            ->exists();

        if ($codeTaken) {
            throw ValidationException::withMessages(['code' => 'This code is already taken.']);
        }

        $barcodeLabel->fill([
            'code' => $data->code,
            'name' => $data->name,
            'type' => $data->type,
            'ezpx' => $data->ezpx,
        ]);
    }
}

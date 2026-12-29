<?php

namespace Modules\Shared\Printing\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Modules\Shared\Printing\Actions\CreateBarcodeLabel;
use Modules\Shared\Printing\Actions\DeleteBarcodeLabel;
use Modules\Shared\Printing\Actions\UpdateBarcodeLabel;
use Modules\Shared\Printing\Data\BarcodeLabelData;
use Modules\Shared\Printing\Http\Resources\BarcodeLabelResource;
use Modules\Shared\Printing\Models\BarcodeLabel;
use Modules\Shared\Printing\Queries\ListBarcodeLabels;

/**
 * Miscellaneous > Barcode & Label: the designs of the GoDEX label printers (`/api/printing/barcode-labels`).
 */
final class BarcodeLabelController
{
    public function __construct(
        private readonly ListBarcodeLabels $listBarcodeLabels,
        private readonly CreateBarcodeLabel $createBarcodeLabel,
        private readonly UpdateBarcodeLabel $updateBarcodeLabel,
        private readonly DeleteBarcodeLabel $deleteBarcodeLabel,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return BarcodeLabelResource::collection($this->listBarcodeLabels->get($request));
    }

    public function show(BarcodeLabel $barcodeLabel): BarcodeLabelResource
    {
        return BarcodeLabelResource::make($barcodeLabel);
    }

    public function store(BarcodeLabelData $data): BarcodeLabelResource
    {
        return BarcodeLabelResource::make($this->createBarcodeLabel->handle($data));
    }

    public function update(BarcodeLabel $barcodeLabel, BarcodeLabelData $data): BarcodeLabelResource
    {
        return BarcodeLabelResource::make($this->updateBarcodeLabel->handle($barcodeLabel, $data));
    }

    public function destroy(BarcodeLabel $barcodeLabel): Response
    {
        $this->deleteBarcodeLabel->handle($barcodeLabel);

        return response()->noContent();
    }
}

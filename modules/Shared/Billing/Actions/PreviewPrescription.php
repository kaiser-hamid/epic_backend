<?php

namespace Modules\Shared\Billing\Actions;

use Modules\Shared\Billing\Exceptions\PrescriptionNotFound;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Files\Contracts\FileStore;
use Modules\Shared\Files\Models\StoredFile;
use Modules\Shared\Printing\Contracts\PdfRenderer;
use Modules\Shared\Printing\Data\PdfDocument;
use Modules\Shared\Printing\Data\PdfPageSetup;

/**
 * The bill's prescription photos as a PDF to look at on screen: one photo per A4 landscape page, in the order taken,
 * each as large as the page allows; nothing else on the page. Not a print: nothing is logged. Built on each request
 * and sent straight back; the PDF itself is never stored. A photo missing from the disk is left out.
 */
final class PreviewPrescription
{
    private const float PAGE_WIDTH = 297;

    private const float PAGE_HEIGHT = 210;

    private const float MARGIN = 10;

    /** Kept off the full height so a photo never spills onto a page of its own. */
    private const float HEIGHT_ALLOWANCE = 2;

    public function __construct(
        private readonly FileStore $files,
        private readonly PdfRenderer $pdfRenderer,
    ) {}

    /**
     * @throws PrescriptionNotFound when the bill has no photo to show
     */
    public function handle(Billing $billing): PdfDocument
    {
        $photos = $billing->documents()->get()
            ->map(fn (StoredFile $file): ?array => $this->photo($file))
            ->filter()
            ->values()
            ->all();

        if ($photos === []) {
            throw new PrescriptionNotFound;
        }

        $content = $this->pdfRenderer->render('billing::prescription', ['photos' => $photos], new PdfPageSetup(
            width: self::PAGE_WIDTH,
            height: self::PAGE_HEIGHT,
            marginTop: self::MARGIN,
            marginBottom: self::MARGIN,
            marginLeft: self::MARGIN,
            marginRight: self::MARGIN,
        ));

        return new PdfDocument($content, "RX-{$billing->invoice_no}.pdf");
    }

    /**
     * The photo as a data URI with its size on the page (mm), fitted inside the margins keeping its proportions;
     * null when it is missing from the disk or not a readable image.
     *
     * @return array{src: string, width: float, height: float}|null
     */
    private function photo(StoredFile $file): ?array
    {
        $content = $this->files->read($file);
        $size = $content === null ? false : getimagesizefromstring($content);

        if ($content === null || $size === false || $size[0] === 0 || $size[1] === 0) {
            return null;
        }

        [$width, $height] = $size;
        $areaWidth = self::PAGE_WIDTH - 2 * self::MARGIN;
        $areaHeight = self::PAGE_HEIGHT - 2 * self::MARGIN - self::HEIGHT_ALLOWANCE;
        $scale = min($areaWidth / $width, $areaHeight / $height);

        return [
            'src' => 'data:'.$size['mime'].';base64,'.base64_encode($content),
            'width' => round($width * $scale, 2),
            'height' => round($height * $scale, 2),
        ];
    }
}

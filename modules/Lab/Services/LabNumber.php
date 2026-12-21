<?php

namespace Modules\Lab\Services;

use Carbon\CarbonInterface;
use Modules\Lab\Exceptions\LabNumbersExhausted;
use Modules\Shared\Numbering\Contracts\NumberGenerator;

/**
 * A tube's LAB No: the day (`yyMMdd`) and its 5-digit counter, `26122100001`. All digits and the legacy length, so the
 * tube label's barcode reads as before; it cannot clash with legacy LAB Nos, which start with 1. One counter for all
 * branches, so a LAB No names one tube.
 */
final class LabNumber
{
    public const string SEQUENCE = 'lab.lab_no';

    private const int LAST_OF_DAY = 99_999;

    public function __construct(private readonly NumberGenerator $numbers) {}

    /**
     * @throws LabNumbersExhausted
     */
    public function next(CarbonInterface $at): string
    {
        $day = $at->format('ymd');
        $counter = $this->numbers->next(self::SEQUENCE, $day);

        if ($counter > self::LAST_OF_DAY) {
            throw new LabNumbersExhausted;
        }

        return $day.str_pad((string) $counter, 5, '0', STR_PAD_LEFT);
    }
}

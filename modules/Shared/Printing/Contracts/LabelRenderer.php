<?php

namespace Modules\Shared\Printing\Contracts;

use Modules\Shared\Printing\Data\FlowedText;
use Modules\Shared\Printing\Enums\LabelCode;
use Modules\Shared\Printing\Exceptions\LabelDesignNotFound;

/**
 * Fills a label design (GoDEX EZPL, designed in GoLabel, kept in `sh_barcode_labels`) for any module.
 * The result is sent as-is to the printer by the frontend's print service. Recording the print is the caller's job
 * (PrintLogger).
 */
interface LabelRenderer
{
    /**
     * @param  LabelCode  $label  the design, by its code
     * @param  array<string, string>  $values  keyed by template variable (`V00`), replacing each `^V00` in the fields
     * @param  int  $copies  copies the printer makes of the label (the design's `^C` setup line); the design is unchanged
     * @param  FlowedText|null  $flowedText  a text run over several variables of the design, printed smaller when it is
     *                                       longer than they hold
     * @return string the printer command, lines ending in CRLF
     *
     * @throws LabelDesignNotFound
     */
    public function render(LabelCode $label, array $values, int $copies = 1, ?FlowedText $flowedText = null): string;
}

<?php

namespace Modules\Shared\Printing\Exceptions;

use Modules\Shared\Printing\Enums\LabelCode;
use Modules\Shared\Support\Exceptions\DomainException;

/**
 * The design of a printed label is not in `sh_barcode_labels`: `BarcodeLabelSeeder` has not run.
 */
final class LabelDesignNotFound extends DomainException
{
    public function __construct(LabelCode $code)
    {
        parent::__construct("The label design \"{$code->value}\" is not set up.");
    }

    public function errorCode(): string
    {
        return 'LABEL_DESIGN_NOT_FOUND';
    }
}

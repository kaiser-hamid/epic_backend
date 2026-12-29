<?php

namespace Modules\Shared\Printing\Exceptions;

use Modules\Shared\Support\Exceptions\DomainException;

/**
 * A design the application prints (`LabelCode`) can be edited but not deleted.
 */
final class BarcodeLabelInUse extends DomainException
{
    public function __construct()
    {
        parent::__construct('This design is used for printing and cannot be deleted.');
    }

    public function errorCode(): string
    {
        return 'BARCODE_LABEL_IN_USE';
    }

    public function status(): int
    {
        return 409;
    }
}

<?php

namespace Modules\Shared\Printing\Enums;

/**
 * What a label design is: a small barcode sticker (sample tubes) or a full label (blood bags).
 */
enum BarcodeLabelType: string
{
    case Barcode = 'barcode';
    case Label = 'label';

    public function label(): string
    {
        return match ($this) {
            self::Barcode => 'Barcode',
            self::Label => 'Label',
        };
    }
}

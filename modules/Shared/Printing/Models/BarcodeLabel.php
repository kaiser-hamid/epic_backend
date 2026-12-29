<?php

namespace Modules\Shared\Printing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Printing\Database\Factories\BarcodeLabelFactory;
use Modules\Shared\Printing\Enums\BarcodeLabelType;
use Modules\Shared\Printing\Enums\LabelCode;

/**
 * A barcode or label design for the GoDEX label printers (morph alias `sh.barcode_label`): `ezpx` holds its EZPL
 * commands, filled and printed through `LabelRenderer`.
 */
#[Table('sh_barcode_labels')]
#[Fillable(['code', 'name', 'type', 'ezpx'])]
#[UseFactory(BarcodeLabelFactory::class)]
final class BarcodeLabel extends Model
{
    /** @use HasFactory<BarcodeLabelFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => BarcodeLabelType::class];
    }

    /**
     * Whether the application prints this design, so its code is fixed and it cannot be deleted.
     */
    public function isPrintedByApplication(): bool
    {
        return LabelCode::tryFrom($this->code) !== null;
    }

    /**
     * The printer runs a command only once its line ends, so every line, the last one (`E`) included, is stored
     * ending in CRLF, whatever the form or file used.
     *
     * @return Attribute<string, string>
     */
    protected function ezpx(): Attribute
    {
        return Attribute::set(fn (string $ezpx): string => preg_replace('/\r\n|\r|\n/', "\r\n", trim($ezpx))."\r\n");
    }
}

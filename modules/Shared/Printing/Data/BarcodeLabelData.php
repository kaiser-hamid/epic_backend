<?php

namespace Modules\Shared\Printing\Data;

use Modules\Shared\Printing\Enums\BarcodeLabelType;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A barcode or label design (`POST` / `PUT printing/barcode-labels[/{id}]`), all fields every time. The code is unique
 * and fixed for a design the application prints (`BarcodeLabelAttributes`). `ezpx` is the EZPL command text, not
 * GoLabel's own project file: it must open the label (`^L`) and end it (`E`), or the printer would print nothing.
 */
#[MapName(SnakeCaseMapper::class)]
final class BarcodeLabelData extends Data
{
    public function __construct(
        #[Max(50), Regex('/^[a-z0-9_]+$/')]
        public string $code,
        #[Max(150)]
        public string $name,
        public BarcodeLabelType $type,
        #[Max(20000), Regex('/^\^L\s*$.*^E\s*\z/ms')]
        public string $ezpx,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'code.regex' => 'The code may only have small letters, numbers and underscores.',
            'ezpx.regex' => 'This is not a complete EZPL design: it needs a ^L line and must end with an E line.',
        ];
    }
}

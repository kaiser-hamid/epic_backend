<?php

namespace Modules\Shared\Billing\Data;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\File;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * An employee sheet for a company's checkup list (`POST billing/corporate-checkups/{company}/employees/import`): the
 * template's `.xlsx`, or a `.csv` with the same columns, at most 5 MB. The extension decides how it is read (an
 * `.xlsx` is a zip to the MIME sniffer); a file that can't be read is refused by `CorporateEmployeeSheet`.
 */
#[MapName(SnakeCaseMapper::class)]
final class ImportCorporateEmployeesData extends Data
{
    public const int MAX_KB = 5_120;

    public function __construct(
        public UploadedFile $file,
    ) {}

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return ['file' => [File::default()->extensions(['xlsx', 'csv'])->max(self::MAX_KB)]];
    }
}

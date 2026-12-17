<?php

namespace Modules\Shared\Billing\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;
use Modules\Shared\Patient\Enums\BloodGroup;
use Modules\Shared\Patient\Enums\Gender;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Throwable;

/**
 * The employee sheet of a company's checkup list (OpenSpout): the template Marketing downloads, and the rows of a
 * filled one (`.xlsx` or `.csv`) as form values.
 *
 * The first row names the columns (`COLUMNS`, case and spacing ignored, in any order, unknown ones ignored). Rows left
 * empty are skipped. Cells are read leniently and left for the employee form's rules (`CorporateEmployeeData`):
 * a phone typed as a number gets its leading 0 back, `+880` is dropped; Gender takes `M` / `F`; Blood Group `A+`;
 * Date of Birth a date cell, `YYYY-MM-DD` or `DD/MM/YYYY`. Exam Group is the group's name.
 */
final class CorporateEmployeeSheet
{
    public const int MAX_ROWS = 2_000;

    /** Form field => column heading. */
    public const array COLUMNS = [
        'employee_code' => 'Employee ID',
        'name' => 'Name',
        'phone' => 'Phone',
        'gender' => 'Gender',
        'age_years' => 'Age',
        'date_of_birth' => 'Date of Birth',
        'designation' => 'Designation',
        'group' => 'Exam Group',
        'blood_group' => 'Blood Group',
        'national_id' => 'NID',
    ];

    /** The columns a sheet must have (Age or Date of Birth too). */
    private const array REQUIRED = ['employee_code', 'name', 'phone', 'gender', 'designation', 'group'];

    /**
     * The filled rows of the first sheet, each with its row number in the sheet (the heading is the first filled row).
     *
     * @return list<array{row: int, values: array<string, string|null>}>
     *
     * @throws ValidationException
     */
    public function rows(UploadedFile $file): array
    {
        // Empty rows are kept so the row count is the row number Marketing sees in the sheet.
        $reader = Str::lower($file->getClientOriginalExtension()) === 'csv'
            ? new CsvReader(new CsvOptions(SHOULD_PRESERVE_EMPTY_ROWS: true))
            : new XlsxReader(new XlsxOptions(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            return $this->read($reader, (string) $file->getRealPath());
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'The file can\'t be read. Upload the template\'s .xlsx, or a .csv with its columns.']);
        } finally {
            $reader->close();
        }
    }

    /**
     * Writes the template to a temporary file and returns its path: the Employees sheet with the headings, and a
     * Help sheet listing the company's active exam groups and the accepted values.
     */
    public function template(Corporate $corporate): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'employees-'.Str::uuid().'.xlsx';
        $bold = (new Style)->withFontBold(true);
        $writer = new XlsxWriter;
        $writer->openToFile($path);

        $writer->getCurrentSheet()->setName('Employees');
        $writer->addRow(Row::fromValuesWithStyle(array_values(self::COLUMNS), $bold));

        $writer->addNewSheetAndMakeItCurrent()->setName('Help');
        $writer->addRow(Row::fromValuesWithStyle(['Exam Group', 'Gender', 'Blood Group'], $bold));

        $groups = CorporateCheckupGroup::query()->where('corporate_id', $corporate->id)->where('is_active', true)->orderBy('name')->pluck('name')->all();
        $genders = array_map(fn (Gender $gender): string => $gender->label(), Gender::cases());
        $bloodGroups = array_map(fn (BloodGroup $group): string => $this->bloodGroupLabel($group), BloodGroup::cases());

        for ($index = 0; $index < max(count($groups), count($genders), count($bloodGroups)); $index++) {
            $writer->addRow(Row::fromValues([$groups[$index] ?? '', $genders[$index] ?? '', $bloodGroups[$index] ?? '']));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['Give Age (years) or Date of Birth (YYYY-MM-DD). Phone: 11-digit mobile, e.g. 01711000000.']));
        $writer->close();

        return $path;
    }

    /**
     * @return list<array{row: int, values: array<string, string|null>}>
     *
     * @throws ValidationException
     */
    private function read(ReaderInterface $reader, string $path): array
    {
        $reader->open($path);
        $fields = null;
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $rowNumber = 0;

            foreach ($sheet->getRowIterator() as $row) {
                $rowNumber++;
                $cells = $row->toArray();

                if ($fields === null) {
                    if ($row->isEmpty()) {
                        continue;
                    }

                    $fields = $this->fields($cells);

                    continue;
                }

                $values = $this->values($fields, $cells);

                if (array_filter($values, fn (?string $value): bool => $value !== null) === []) {
                    continue;
                }

                if (count($rows) === self::MAX_ROWS) {
                    throw ValidationException::withMessages(['file' => 'A sheet can hold at most '.self::MAX_ROWS.' employees; split it.']);
                }

                $rows[] = ['row' => $rowNumber, 'values' => $values];
            }

            break;
        }

        if ($fields === null || $rows === []) {
            throw ValidationException::withMessages(['file' => 'The sheet has no employees.']);
        }

        return $rows;
    }

    /**
     * The form field of each heading's column.
     *
     * @param  array<int, mixed>  $headings
     * @return array<int, string> column index => form field
     *
     * @throws ValidationException
     */
    private function fields(array $headings): array
    {
        $byHeading = [];

        foreach (self::COLUMNS as $field => $heading) {
            $byHeading[$this->key($heading)] = $field;
        }

        $fields = [];

        foreach ($headings as $column => $heading) {
            $field = $byHeading[$this->key($this->text($heading) ?? '')] ?? null;

            if ($field !== null) {
                $fields[$column] = $field;
            }
        }

        $missing = array_diff(self::REQUIRED, $fields);

        if (! in_array('age_years', $fields, true) && ! in_array('date_of_birth', $fields, true)) {
            $missing[] = 'age_years';
        }

        if ($missing !== []) {
            $headings = array_map(fn (string $field): string => self::COLUMNS[$field], $missing);

            throw ValidationException::withMessages(['file' => 'The sheet is missing the column(s): '.implode(', ', $headings).'. Use the template.']);
        }

        return $fields;
    }

    /**
     * @param  array<int, string>  $fields
     * @param  array<int, mixed>  $cells
     * @return array<string, string|null>
     */
    private function values(array $fields, array $cells): array
    {
        $values = array_fill_keys(array_keys(self::COLUMNS), null);

        foreach ($fields as $column => $field) {
            $values[$field] = $this->cell($field, $cells[$column] ?? null);
        }

        return $values;
    }

    private function cell(string $field, mixed $value): ?string
    {
        if ($field === 'date_of_birth' && $value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $text = $this->text($value);

        return match (true) {
            $text === null => null,
            $field === 'phone' => $this->phone($text),
            $field === 'gender' => $this->gender($text),
            $field === 'blood_group' => $this->bloodGroup($text),
            $field === 'date_of_birth' => $this->date($text),
            default => $text,
        };
    }

    private function text(mixed $value): ?string
    {
        $text = match (true) {
            $value === null => '',
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) && floor($value) === $value => (string) (int) $value,
            is_scalar($value) => (string) $value,
            default => '',
        };

        $text = trim($text);

        return $text === '' ? null : $text;
    }

    private function phone(string $text): string
    {
        $digits = (string) preg_replace('/[\s\-()]/', '', $text);
        $digits = (string) preg_replace('/^\+?880/', '0', $digits);

        return preg_match('/^1\d{9}$/', $digits) === 1 ? '0'.$digits : $digits;
    }

    private function gender(string $text): string
    {
        return match (Str::lower($text)) {
            'm' => Gender::Male->value,
            'f' => Gender::Female->value,
            default => Str::lower($text),
        };
    }

    private function bloodGroup(string $text): string
    {
        $compact = Str::upper((string) preg_replace('/\s+/', '', $text));

        if (preg_match('/^(AB|A|B|O)(\+|-|_?POS(ITIVE)?|_?NEG(ATIVE)?|\(\+\)|\(-\))$/', $compact, $match) !== 1) {
            return $compact;
        }

        $positive = str_contains($match[2], '+') || str_contains($match[2], 'POS');

        return $match[1].($positive ? '_POS' : '_NEG');
    }

    private function bloodGroupLabel(BloodGroup $group): string
    {
        return $group->abo().(str_ends_with($group->value, '_POS') ? '+' : '-');
    }

    private function date(string $text): string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $format) {
            $date = CarbonImmutable::createFromFormat('!'.$format, $text);

            if ($date !== null && $date->format($format) === $text) {
                return $date->format('Y-m-d');
            }
        }

        return $text;
    }

    private function key(string $heading): string
    {
        return (string) preg_replace('/[^a-z]/', '', Str::lower($heading));
    }
}

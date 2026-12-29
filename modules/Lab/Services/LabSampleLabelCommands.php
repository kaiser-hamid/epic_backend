<?php

namespace Modules\Lab\Services;

use Modules\Lab\Enums\LabTestStatus;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;
use Modules\Shared\Billing\Data\InvoiceSummary;
use Modules\Shared\Patient\Data\PatientSummary;
use Modules\Shared\Patient\Enums\Gender;
use Modules\Shared\Printing\Contracts\LabelRenderer;
use Modules\Shared\Printing\Enums\LabelCode;

/**
 * The printer commands of tube labels (label design `lab_sample_label`). The renderer cuts each value to the length
 * the design declares for its variable:
 * - `V00` (barcode): the LAB No
 * - `V01`: `{invoice no}|{LAB No}`, e.g. `NE2612312523|12612542369`
 * - `V02`: the short names of the tube's exams (the name of an exam without one, never its code), comma separated,
 *   as many as fit the line
 * - `V03`: `{M|F|O}-{age} {print time}`, e.g. `F-50Y 29/12/2026 08:30 PM`
 * - `V04`: the exams that did not fit `V02`, on a second line; empty when all did
 */
final class LabSampleLabelCommands
{
    /** The length the design declares for `V02`, the first line of exams. */
    private const int EXAMS_LINE_LENGTH = 20;

    public function __construct(private readonly LabelRenderer $labels) {}

    /**
     * @param  iterable<LabSample>  $samples  with `tests.part`
     * @return array<int, string> keyed by tube id
     */
    public function for(InvoiceSummary $invoice, ?PatientSummary $patient, iterable $samples): array
    {
        $printedAt = now()->format('d/m/Y h:i A');
        $commands = [];

        foreach ($samples as $sample) {
            [$exams, $moreExams] = $this->examLines($sample->tests
                ->filter(fn (LabTest $test): bool => $test->status === LabTestStatus::Active)
                ->map(fn (LabTest $test): string => $test->part->short_name ?? $test->part->name)
                ->unique()
                ->implode(','));

            $commands[$sample->id] = $this->labels->render(LabelCode::LabSample, [
                'V00' => $sample->lab_no,
                'V01' => $invoice->invoiceNo.'|'.$sample->lab_no,
                'V02' => $exams,
                'V03' => $this->genderAndAge($patient).' '.$printedAt,
                'V04' => $moreExams,
            ]);
        }

        return $commands;
    }

    /**
     * Breaks the exams after the last name that fits the first line; a first name longer than the line is cut there.
     *
     * @return array{0: string, 1: string}
     */
    private function examLines(string $exams): array
    {
        if (mb_strlen($exams) <= self::EXAMS_LINE_LENGTH) {
            return [$exams, ''];
        }

        $break = mb_strrpos(mb_substr($exams, 0, self::EXAMS_LINE_LENGTH + 1), ',');

        return $break === false
            ? [mb_substr($exams, 0, self::EXAMS_LINE_LENGTH), mb_substr($exams, self::EXAMS_LINE_LENGTH)]
            : [mb_substr($exams, 0, $break), mb_substr($exams, $break + 1)];
    }

    private function genderAndAge(?PatientSummary $patient): string
    {
        return match ($patient?->gender) {
            Gender::Male => 'M',
            Gender::Female => 'F',
            Gender::Other => 'O',
            null => '',
        }.'-'.($patient?->ageLabel() ?? '');
    }
}

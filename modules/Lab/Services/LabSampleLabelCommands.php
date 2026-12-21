<?php

namespace Modules\Lab\Services;

use Modules\Lab\Enums\LabTestStatus;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;
use Modules\Shared\Billing\Data\InvoiceSummary;
use Modules\Shared\Patient\Data\PatientSummary;
use Modules\Shared\Patient\Enums\Gender;
use Modules\Shared\Printing\Contracts\LabelRenderer;

/**
 * The printer commands of tube labels (`lab_sample_label.ezpx`, the Blood Bank sample label's layout): the LAB No
 * barcode, the invoice no (without its branch code) and LAB No, the short names of the tube's exams, and the
 * patient's gender and age with the print time.
 */
final class LabSampleLabelCommands
{
    private const string TEMPLATE = 'lab_sample_label.ezpx';

    /** Invoice numbers start with the branch code (`NB2610310001`); the label leaves it out. */
    private const int BRANCH_CODE_LENGTH = 2;

    /** What fits the label's exam line. */
    private const int EXAMS_WIDTH = 20;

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
            $exams = $sample->tests
                ->filter(fn (LabTest $test): bool => $test->status === LabTestStatus::Active)
                ->map(fn (LabTest $test): string => $test->part->short_name ?? $test->part->code)
                ->unique()
                ->implode(',');

            $commands[$sample->id] = $this->labels->render(self::TEMPLATE, [
                'V00' => $sample->lab_no,
                'V01' => substr($invoice->invoiceNo, self::BRANCH_CODE_LENGTH).'|'.$sample->lab_no,
                'V02' => mb_substr($exams, 0, self::EXAMS_WIDTH),
                'V03' => $this->genderAndAge($patient).' '.$printedAt,
            ]);
        }

        return $commands;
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

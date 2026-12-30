<?php

namespace Modules\Lab\Services;

use Modules\Lab\Enums\LabTestStatus;
use Modules\Lab\Models\LabSample;
use Modules\Lab\Models\LabTest;
use Modules\Shared\Billing\Data\InvoiceSummary;
use Modules\Shared\Patient\Data\PatientSummary;
use Modules\Shared\Patient\Enums\Gender;
use Modules\Shared\Printing\Contracts\LabelRenderer;
use Modules\Shared\Printing\Data\FlowedText;
use Modules\Shared\Printing\Enums\LabelCode;

/**
 * The printer commands of tube labels (label design `lab_sample_label`). The renderer cuts each value to the length
 * the design declares for its variable:
 * - `V00` (barcode): the LAB No
 * - `V01`: `{invoice no}|{LAB No}`, e.g. `NE2612312523|12612542369`
 * - `V02`, `V03`: the short names of the tube's exams (the name of an exam without one, never its code), comma
 *   separated, over two lines; both print smaller when the exams are longer than the two lines hold
 * - `V04`: `{M|F|O}-{age} {print time}`, e.g. `F-50Y 31/12/2026 08:30 PM`
 */
final class LabSampleLabelCommands
{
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
                ->map(fn (LabTest $test): string => $test->part->short_name ?? $test->part->name)
                ->unique()
                ->implode(',');

            $commands[$sample->id] = $this->labels->render(LabelCode::LabSample, [
                'V00' => $sample->lab_no,
                'V01' => $invoice->invoiceNo.'|'.$sample->lab_no,
                'V04' => $this->genderAndAge($patient).' '.$printedAt,
            ], flowedText: new FlowedText($exams, ['V02', 'V03']));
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

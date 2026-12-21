<?php

namespace Modules\Lab\Enums;

/**
 * What Lab prints, as `sh_print_logs` records it.
 */
enum LabPrintDocumentType: string
{
    case SampleLabel = 'lab.sample_label';
}

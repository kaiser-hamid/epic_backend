<?php

namespace Modules\Shared\Printing\Enums;

/**
 * The label designs the application prints, by their `sh_barcode_labels.code`. These designs can be edited, but their
 * code cannot change and they cannot be deleted. A new printed label: a case here and its design in
 * `BarcodeLabelSeeder`.
 */
enum LabelCode: string
{
    case BloodBankSample = 'bb_barcode_label';
    case BloodBagPatient = 'bb_bag_label';
    case BloodBagStorage = 'bb_bg_storage_bag_label';
    case LabSample = 'lab_sample_label';
}

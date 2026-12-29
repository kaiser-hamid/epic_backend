<?php

namespace Modules\Shared\Printing\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Filesystem\Filesystem;
use Modules\Shared\Printing\Enums\BarcodeLabelType;
use Modules\Shared\Printing\Enums\LabelCode;
use Modules\Shared\Printing\Models\BarcodeLabel;

/**
 * The first barcode and label designs, read from `ezpx/{code}.ezpx` beside this class. The files are only the starting
 * point: printing uses the table. Matched on code, so re-running adds missing designs and leaves edited or deleted
 * ones alone.
 */
final class BarcodeLabelSeeder extends Seeder
{
    /**
     * @var array<string, array{0: string, 1: BarcodeLabelType}> code => [name, type]
     */
    private const array DESIGNS = [
        LabelCode::BloodBankSample->value => ['Blood Bank Sample Barcode', BarcodeLabelType::Barcode],
        LabelCode::LabSample->value => ['Lab Sample Barcode', BarcodeLabelType::Barcode],
        LabelCode::BloodBagPatient->value => ['Blood Bag Patient Label', BarcodeLabelType::Label],
        LabelCode::BloodBagStorage->value => ['Blood Bag Storage Label', BarcodeLabelType::Label],
        'bb_bag_label_copy' => ['Blood Bag Patient Label (Copy)', BarcodeLabelType::Label],
    ];

    public function run(Filesystem $files): void
    {
        foreach (self::DESIGNS as $code => [$name, $type]) {
            BarcodeLabel::withTrashed()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'type' => $type,
                'ezpx' => $files->get(__DIR__."/ezpx/{$code}.ezpx"),
            ]);
        }
    }
}

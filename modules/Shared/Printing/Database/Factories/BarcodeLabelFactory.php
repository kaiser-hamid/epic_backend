<?php

namespace Modules\Shared\Printing\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\Printing\Enums\BarcodeLabelType;
use Modules\Shared\Printing\Models\BarcodeLabel;

/**
 * @extends Factory<BarcodeLabel>
 */
final class BarcodeLabelFactory extends Factory
{
    protected $model = BarcodeLabel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->numerify('label_####'),
            'name' => fake()->words(3, true),
            'type' => BarcodeLabelType::Label,
            'ezpx' => "^Q25,2\n^W38\n^C1\n^L\nV00,12,,jl28\nAB,5,83,1,1,0,0,^V00\nE\n",
        ];
    }
}

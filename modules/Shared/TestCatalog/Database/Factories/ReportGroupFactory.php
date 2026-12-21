<?php

namespace Modules\Shared\TestCatalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\TestCatalog\Models\ReportGroup;

/**
 * @extends Factory<ReportGroup>
 */
final class ReportGroupFactory extends Factory
{
    protected $model = ReportGroup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'report_header' => mb_strtoupper(fake()->words(2, true)).' REPORT',
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}

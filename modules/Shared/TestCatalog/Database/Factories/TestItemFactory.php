<?php

namespace Modules\Shared\TestCatalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Enums\ReportType;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * A Pathology Regular exam of a Lab department, without delivery hours, unless a state says otherwise.
 *
 * @extends Factory<TestItem>
 */
final class TestItemFactory extends Factory
{
    protected $model = TestItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'department_id' => DepartmentFactory::new(),
            'code' => fake()->unique()->numerify('ITEM-#####'),
            'name' => fake()->unique()->words(3, true),
            'kind' => TestItemKind::Exam,
            'department_name' => fn (array $attributes): string => Department::findOrFail($attributes['department_id'])->name,
            'discount_group' => DiscountGroup::PathologyRegular,
            'rate' => fake()->numberBetween(100, 5000) * 100,
            'is_active' => true,
        ];
    }

    /**
     * A service of a Blood Bank process department: billing it opens a Blood Bank case.
     */
    public function bloodBank(): self
    {
        return $this->state([
            'department_id' => DepartmentFactory::new()->bloodBank(),
            'kind' => TestItemKind::Service,
            'discount_group' => DiscountGroup::BloodBank,
        ]);
    }

    /**
     * A service of a Blood Bank charge department: billed with a case, but never opens one.
     */
    public function bloodBankCharge(): self
    {
        return $this->state([
            'department_id' => DepartmentFactory::new()->bloodBank()->charge(),
            'kind' => TestItemKind::Service,
            'discount_group' => DiscountGroup::BloodBank,
        ]);
    }

    /**
     * A charge that is not a test: no delivery time or status, and no share of the bill's rounding while the bill
     * has an exam.
     */
    public function service(): self
    {
        return $this->state(['kind' => TestItemKind::Service]);
    }

    /**
     * The exam's report is ready this many hours after billing, or `$urgentHours` when the line is urgent.
     */
    public function deliveryHours(int $normalHours, ?int $urgentHours = null): self
    {
        return $this->state(['normal_delivery_hours' => $normalHours, 'urgent_delivery_hours' => $urgentHours]);
    }

    /**
     * An urgent delivery charge (DC050…) of a Lab charge department, allowing `$minLines` to `$maxLines` urgent
     * lines (null = no upper limit), never discounted.
     */
    public function urgentDelivery(int $minLines, ?int $maxLines): self
    {
        return $this->state([
            'department_id' => DepartmentFactory::new()->charge(),
            'kind' => TestItemKind::UrgentDelivery,
            'discount_group' => null,
            'discount_rate_bp' => 0,
            'discount_not_allowed' => true,
            'urgent_min_lines' => $minLines,
            'urgent_max_lines' => $maxLines,
        ]);
    }

    /**
     * A tube or needle (`$isChild`: the child butterfly needle) of the Lab charge department, never discounted.
     */
    public function consumable(ConsumableType $type, bool $isChild = false): self
    {
        return $this->state([
            'department_id' => DepartmentFactory::new()->charge(),
            'kind' => TestItemKind::Consumable,
            'consumable_type' => $type,
            'is_child' => $isChild,
            'discount_group' => null,
            'discount_rate_bp' => 0,
            'discount_not_allowed' => true,
        ]);
    }

    /**
     * How the exam's sample is collected: its service items (`$serviceItems`, tubes and needles in order, all active;
     * no tube = the patient brings the sample, no needle = none is drawn), its own tube (`$individually`; else shared
     * on a bill by the exams with the same sequence, department, tube and sample type), its own needle (`$ownNeedle`;
     * else one per sequence) and its sample type.
     *
     * @param  list<TestItem>  $serviceItems
     */
    public function collection(
        array $serviceItems,
        bool $individually = false,
        ?SampleType $sampleType = null,
        bool $ownNeedle = false,
    ): self {
        return $this
            ->state([
                'collect_individually' => $individually,
                'collect_needle_individually' => $ownNeedle,
                'sample_type_id' => $sampleType?->id,
            ])
            ->afterCreating(function (TestItem $exam) use ($serviceItems): void {
                foreach ($serviceItems as $index => $item) {
                    $exam->serviceItems()->create(['service_item_id' => $item->id, 'position' => $index + 1]);
                }
            });
    }

    /**
     * Drawn at this collection sequence only (legacy SCN; 1 = the first draw): the exam lists itself once, its number
     * of collection times reaching it.
     */
    public function drawnAt(int $sequence): self
    {
        return $this
            ->state(['collection_times' => $sequence])
            ->afterCreating(function (TestItem $exam) use ($sequence): void {
                $exam->collections()->create(['part_item_id' => $exam->id, 'sequence' => $sequence, 'position' => 1]);
            });
    }

    /**
     * A group of exams (panel, GTT) collected as these, in order: each [exam, sequence (default 1), own tube]. Its
     * number of collection times is the highest sequence.
     *
     * @param  list<array{0: TestItem, 1?: int, 2?: bool}>  $collections
     */
    public function panel(array $collections): self
    {
        $times = max(1, ...array_map(fn (array $collection): int => $collection[1] ?? 1, $collections));

        return $this->state(['collection_times' => $times])->afterCreating(function (TestItem $panel) use ($collections): void {
            foreach ($collections as $index => $collection) {
                $panel->collections()->create([
                    'part_item_id' => $collection[0]->id,
                    'sequence' => $collection[1] ?? 1,
                    'own_tube' => $collection[2] ?? false,
                    'position' => $index + 1,
                ]);
            }
        });
    }

    /**
     * Prints on the report page it shares with the bill's other exams of `$group`.
     */
    public function reportGroup(ReportGroup $group): self
    {
        return $this->state(['report_type' => ReportType::Group, 'report_group_id' => $group->id]);
    }

    public function discountGroup(?DiscountGroup $discountGroup): self
    {
        return $this->state(['discount_group' => $discountGroup]);
    }

    /**
     * Overrides the bill's discount policy for this item, in percent (0 = Discount Not Allowed).
     */
    public function discountPercent(int $percent): self
    {
        return $this->state(['discount_rate_bp' => $percent * 100, 'discount_not_allowed' => $percent === 0]);
    }

    /**
     * Never discounted on a bill (Discount Not Allowed, own discount 0).
     */
    public function discountNotAllowed(): self
    {
        return $this->discountPercent(0);
    }
}

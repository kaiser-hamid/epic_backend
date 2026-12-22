<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Modules\Shared\TestCatalog\Models\TestItem;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->catalogAdmin = User::factory()->create();
    grantInBranch($this->catalogAdmin, $this->branch, SharedPermission::TestItemView, SharedPermission::TestItemUpdate);
    $this->needle = TestItem::factory()->consumable(ConsumableType::Needle)->create();
    $this->fluoride = TestItem::factory()->consumable(ConsumableType::Tube)->create(['code' => 'CNT003', 'name' => 'Fluoride Tube']);
    $this->urineVial = TestItem::factory()->consumable(ConsumableType::Tube)->create(['code' => 'CNT007', 'name' => 'Urine Vial']);
});

/**
 * Sends a request to an exam's Additional Settings as the catalog admin.
 *
 * @param  array<string, mixed>  $payload
 */
function examSettings(mixed $test, TestItem $exam, string $method = 'GET', string $tab = '', array $payload = []): TestResponse
{
    $path = "/api/catalog/test-items/{$exam->id}/settings".($tab === '' ? '' : "/{$tab}");

    return signInToBranch($test, $test->catalogAdmin, $test->branch)->json($method, $path, $payload);
}

it('counts a panel\'s active sample collections, labels and sequences, and previews its needles and tubes', function () {
    $glucose = TestItem::factory()->collection([$this->fluoride, $this->needle])->create(['code' => 'BC001']);
    $urineSugar = TestItem::factory()->collection([$this->urineVial])->create(['code' => 'BC004']);
    $gtt = TestItem::factory()->panel([
        [$glucose, 1, true], [$urineSugar, 1, true], [$glucose, 2, true], [$urineSugar, 2, true],
    ])->create();
    $gtt->collections()->create(['part_item_id' => $glucose->id, 'sequence' => 3, 'own_tube' => true, 'is_active' => false, 'position' => 5]);

    examSettings($this, $gtt)
        ->assertOk()
        ->assertJsonPath('data.is_panel', true)
        ->assertJsonPath('data.collections.*.part.code', ['BC001', 'BC004', 'BC001', 'BC004', 'BC001'])
        ->assertJsonPath('data.collections.*.sequence', [1, 1, 2, 2, 3])
        ->assertJsonPath('data.collections.4.is_active', false)
        ->assertJsonPath('data.counts', ['sample_collections' => 4, 'labels' => 4, 'collection_times' => 2])
        ->assertJsonPath('data.preview.needles.*.quantity', [2])
        ->assertJsonPath('data.preview.tubes.*.code', ['CNT003', 'CNT007'])
        ->assertJsonPath('data.preview.tubes.*.quantity', [2, 2]);

    examSettings($this, $glucose)->assertJsonPath('data.is_panel', false)
        ->assertJsonPath('data.counts', ['sample_collections' => 1, 'labels' => 1, 'collection_times' => 1]);
});

it('puts a Group Report exam in a report group, and only a Group Report, with what the phlebotomist is shown, then audits it', function () {
    $exam = TestItem::factory()->create();
    $biochemistry = ReportGroup::factory()->create();
    $retired = ReportGroup::factory()->create(['is_active' => false]);
    $save = fn (array $payload) => examSettings($this, $exam, 'PUT', 'sample-report', $payload);

    $save(['report_type' => 'group'])->assertJsonValidationErrors(['report_group_id' => 'Pick the report group this exam shares a page with.']);
    $save(['report_type' => 'single', 'report_group_id' => $biochemistry->id])->assertJsonValidationErrors(['report_group_id' => 'Only a Group Report has a report group.']);
    $save(['report_type' => 'group', 'report_group_id' => $retired->id])->assertJsonValidationErrors(['report_group_id' => 'Pick an active report group.']);

    $save(['report_type' => 'group', 'report_group_id' => $biochemistry->id, 'min_collection_volume' => '2 ml', 'collection_instructions' => 'Fasting 8 hours.'])
        ->assertOk()
        ->assertJsonPath('data.sample_report.report_type', 'group')
        ->assertJsonPath('data.sample_report.report_group.id', $biochemistry->id)
        ->assertJsonPath('data.sample_report.min_collection_volume', '2 ml');

    expect(AuditLog::where('action', AuditAction::TestItemSettingsUpdated)->sole()->new_values)->toBe([
        'min_collection_volume' => '2 ml',
        'collection_instructions' => 'Fasting 8 hours.',
        'report_type' => 'group',
        'report_group_id' => $biochemistry->id,
    ]);
});

it('lists an exam\'s active tubes and needles once each, with at most one active needle of each kind', function () {
    $exam = TestItem::factory()->create();
    $oldTube = TestItem::factory()->consumable(ConsumableType::Tube)->create(['is_active' => false]);
    $otherNeedle = TestItem::factory()->consumable(ConsumableType::Needle)->create();
    $save = fn (array $rows, int $times = 1) => examSettings($this, $exam, 'PUT', 'vacuette', [
        'collect_individually' => true,
        'collect_needle_individually' => true,
        'collection_times' => $times,
        'service_items' => array_map(fn (array $row): array => ['service_item_id' => $row[0]->id, 'is_active' => $row[1] ?? true], $rows),
    ]);

    $save([[TestItem::factory()->create()], [$oldTube], [$this->needle], [$this->needle]])->assertJsonValidationErrors([
        'service_items.0.service_item_id' => 'Pick a tube or needle.',
        'service_items.1.service_item_id' => 'Pick an active tube or needle.',
        'service_items.3.service_item_id' => 'This item is already listed.',
    ]);
    $save([[$this->needle], [$otherNeedle]])->assertJsonValidationErrors(['service_items' => 'Only one adult needle can be active.']);

    $save([[$this->fluoride], [$this->needle], [$otherNeedle, false], [$this->urineVial]], times: 3)
        ->assertOk()
        ->assertJsonPath('data.vacuette.service_items.*.item.code', ['CNT003', $this->needle->code, $otherNeedle->code, 'CNT007'])
        ->assertJsonPath('data.vacuette.service_items.2.is_active', false)
        ->assertJsonPath('data.counts', ['sample_collections' => 6, 'labels' => 6, 'collection_times' => 3])
        ->assertJsonPath('data.preview.needles.*.quantity', [3])
        ->assertJsonPath('data.preview.tubes.*.quantity', [3, 3]);

    $save([[$this->fluoride, false]])
        ->assertOk()
        ->assertJsonPath('data.counts.sample_collections', 1)
        ->assertJsonPath('data.preview', ['needles' => [], 'tubes' => []]);
});

it('keeps sample collection sequences within the exam\'s number of collection times, and allows none without one', function () {
    $exam = TestItem::factory()->create();
    $collectedAt = fn (int $sequence) => examSettings($this, $exam, 'PUT', 'collections', ['collections' => [['part_item_id' => $exam->id, 'sequence' => $sequence]]]);
    $drawnTimes = fn (?int $times) => examSettings($this, $exam, 'PUT', 'vacuette', [
        'collect_individually' => false, 'collect_needle_individually' => false, 'collection_times' => $times, 'service_items' => [],
    ]);

    $collectedAt(2)->assertJsonValidationErrors(['collections.0.sequence' => 'At most 1, the Number of Collection Time on Vacuette & Needle.']);
    $drawnTimes(2)->assertOk();
    $collectedAt(2)->assertOk();
    $drawnTimes(1)->assertJsonValidationErrors(['collection_times' => 'Sample Collections use sequence 2; change them first.']);
    $drawnTimes(null)->assertJsonValidationErrors(['collection_times' => 'Sample Collections use sequence 2; change them first.']);

    examSettings($this, $exam, 'PUT', 'collections', ['collections' => []])->assertOk();
    $drawnTimes(null)->assertOk()
        ->assertJsonPath('data.vacuette.collection_times', null)
        ->assertJsonPath('data.counts', ['sample_collections' => 0, 'labels' => 0, 'collection_times' => 0]);
    $collectedAt(1)->assertJsonValidationErrors(['collections' => 'Nothing is collected: set the Number of Collection Time on Vacuette & Needle first.']);
});

it('keeps sample collections one level deep', function () {
    $glucose = TestItem::factory()->create(['code' => 'BC001', 'collection_times' => 2]);
    $gtt = TestItem::factory()->panel([[$glucose]])->create(['code' => 'BC011', 'collection_times' => 2]);
    $gtt3 = TestItem::factory()->create();
    $save = fn (TestItem $exam, array $rows) => examSettings($this, $exam, 'PUT', 'collections', [
        'collections' => array_map(fn (array $row): array => ['part_item_id' => $row[0]->id, 'sequence' => $row[1] ?? 1], $rows),
    ]);

    $save($gtt3, [[$gtt]])->assertJsonValidationErrors(['collections.0.part_item_id' => 'BC011 is a group of exams; pick its exams instead.']);
    $save($glucose, [[$gtt3]])->assertJsonValidationErrors(['collections' => 'This exam is listed by BC011, so it cannot list other exams.']);
    $save($gtt3, [[$glucose], [$glucose]])->assertJsonValidationErrors(['collections.1.part_item_id' => 'This exam is already listed at this sequence.']);

    $save($glucose, [[$glucose, 2]])->assertOk()->assertJsonPath('data.is_panel', false)->assertJsonPath('data.collections.0.sequence', 2);
    $save($gtt, [[$gtt], [$glucose, 2]])->assertOk()->assertJsonPath('data.collections.*.part.code', ['BC011', 'BC001']);
    $save($gtt, [])->assertOk()->assertJsonPath('data.is_panel', false);
});

it('gives Additional Settings to exams only', function () {
    $service = TestItem::factory()->create(['kind' => 'service']);

    examSettings($this, $service)->assertUnprocessable()->assertJson(['code' => 'TEST_ITEM_NOT_EXAM']);
});

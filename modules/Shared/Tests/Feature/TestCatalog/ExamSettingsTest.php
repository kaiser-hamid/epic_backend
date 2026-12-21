<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Rbac\Enums\SharedPermission;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\NeedleRequirement;
use Modules\Shared\TestCatalog\Models\CollectionTime;
use Modules\Shared\TestCatalog\Models\ReportGroup;
use Modules\Shared\TestCatalog\Models\TestItem;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->catalogAdmin = User::factory()->create();
    grantInBranch($this->catalogAdmin, $this->branch, SharedPermission::TestItemView, SharedPermission::TestItemUpdate);
    $this->needle = TestItem::factory()->consumable(ConsumableRole::Needle)->create();
    $this->fluoride = TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'C0003', 'name' => 'Fluoride Tube']);
    $this->urineVial = TestItem::factory()->consumable(ConsumableRole::Container)->create(['code' => 'C0007', 'name' => 'Urine Vial']);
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

it('counts a panel\'s sample collections, labels and collection times, and previews its needles and tubes', function () {
    $twoHours = CollectionTime::factory()->create(['name' => '2 hrs after 75 gm glucose']);
    $glucose = TestItem::factory()->collection($this->fluoride)->create(['code' => 'BC001']);
    $urineSugar = TestItem::factory()->collection($this->urineVial, NeedleRequirement::None)->create(['code' => 'BC004']);
    $gtt = TestItem::factory()->panel([
        [$glucose, null, true], [$urineSugar, null, true], [$glucose, $twoHours, true], [$urineSugar, $twoHours, true],
    ])->create();

    examSettings($this, $gtt)
        ->assertOk()
        ->assertJsonPath('data.is_panel', true)
        ->assertJsonPath('data.collections.*.part.code', ['BC001', 'BC004', 'BC001', 'BC004'])
        ->assertJsonPath('data.collections.2.collection_time.name', '2 hrs after 75 gm glucose')
        ->assertJsonPath('data.counts', ['sample_collections' => 4, 'labels' => 4, 'collection_times' => 2])
        ->assertJsonPath('data.preview.needles', 2)
        ->assertJsonPath('data.preview.containers.*.code', ['C0003', 'C0007'])
        ->assertJsonPath('data.preview.containers.*.quantity', [2, 2]);

    examSettings($this, $glucose)->assertJsonPath('data.is_panel', false)
        ->assertJsonPath('data.counts', ['sample_collections' => 1, 'labels' => 1, 'collection_times' => 1]);
});

it('puts a Group Report exam in a report group, and only a Group Report, then audits it', function () {
    $exam = TestItem::factory()->create();
    $biochemistry = ReportGroup::factory()->create();
    $retired = ReportGroup::factory()->create(['is_active' => false]);
    $save = fn (array $payload) => examSettings($this, $exam, 'PUT', 'sample-report', $payload);

    $save(['report_type' => 'group'])->assertJsonValidationErrors(['report_group_id' => 'Pick the report group this exam shares a page with.']);
    $save(['report_type' => 'single', 'report_group_id' => $biochemistry->id])->assertJsonValidationErrors(['report_group_id' => 'Only a Group Report has a report group.']);
    $save(['report_type' => 'group', 'report_group_id' => $retired->id])->assertJsonValidationErrors(['report_group_id' => 'Pick an active report group.']);

    $save(['report_type' => 'group', 'report_group_id' => $biochemistry->id])
        ->assertOk()
        ->assertJsonPath('data.sample_report.report_type', 'group')
        ->assertJsonPath('data.sample_report.report_group.id', $biochemistry->id);

    expect(AuditLog::where('action', AuditAction::TestItemSettingsUpdated)->sole()->new_values)
        ->toBe(['report_type' => 'group', 'report_group_id' => $biochemistry->id]);
});

it('takes only an active container as an exam\'s tube', function () {
    $exam = TestItem::factory()->create();
    $oldTube = TestItem::factory()->consumable(ConsumableRole::Container)->create(['is_active' => false]);

    foreach ([$this->needle, $oldTube] as $notAContainer) {
        examSettings($this, $exam, 'PUT', 'vacuette', ['container_item_id' => $notAContainer->id, 'collect_individually' => false, 'needle' => 'shared'])
            ->assertJsonValidationErrors(['container_item_id' => 'Pick an active container.']);
    }

    examSettings($this, $exam, 'PUT', 'vacuette', ['container_item_id' => $this->fluoride->id, 'collect_individually' => true, 'needle' => 'separate'])
        ->assertOk()
        ->assertJsonPath('data.vacuette.container.code', 'C0003')
        ->assertJsonPath('data.preview.needles', 1);
});

it('keeps sample collections one level deep', function () {
    $glucose = TestItem::factory()->create(['code' => 'BC001']);
    $gtt = TestItem::factory()->panel([[$glucose]])->create(['code' => 'BC011']);
    $gtt3 = TestItem::factory()->create();
    $save = fn (TestItem $exam, array $parts) => examSettings($this, $exam, 'PUT', 'collections', [
        'collections' => array_map(fn (TestItem $part): array => ['part_item_id' => $part->id], $parts),
    ]);

    $save($gtt3, [$gtt])->assertJsonValidationErrors(['collections.0.part_item_id' => 'BC011 has sample collections of its own; pick its parts instead.']);
    $save($glucose, [$gtt3])->assertJsonValidationErrors(['collections' => 'This exam is a sample collection of BC011, so it cannot have its own.']);
    $save($gtt3, [$glucose, $glucose])->assertJsonValidationErrors(['collections.1.part_item_id' => 'This exam is already listed at this collection time.']);

    $save($gtt, [$gtt, $glucose])->assertOk()->assertJsonPath('data.collections.*.part.code', ['BC011', 'BC001']);
    $save($gtt, [])->assertOk()->assertJsonPath('data.is_panel', false);
});

it('gives Additional Settings to exams only', function () {
    $service = TestItem::factory()->create(['kind' => 'service']);

    examSettings($this, $service)->assertUnprocessable()->assertJson(['code' => 'TEST_ITEM_NOT_EXAM']);
});

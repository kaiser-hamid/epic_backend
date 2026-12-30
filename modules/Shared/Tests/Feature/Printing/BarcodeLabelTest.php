<?php

use Illuminate\Testing\TestResponse;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Audit\Models\AuditLog;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Printing\Contracts\LabelRenderer;
use Modules\Shared\Printing\Database\Seeders\BarcodeLabelSeeder;
use Modules\Shared\Printing\Enums\LabelCode;
use Modules\Shared\Printing\Exceptions\LabelDesignNotFound;
use Modules\Shared\Printing\Models\BarcodeLabel;
use Modules\Shared\Rbac\Enums\SharedPermission;

const LABEL_DESIGN = "^W38\n^C1\n^L\nV00,12,,jl28\nAB,5,83,1,1,0,0,^V00\nE";

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->labelAdmin = User::factory()->create();
});

/**
 * Sends a request to the barcode label designs as the label admin, granted view and manage unless the test grants
 * otherwise.
 *
 * @param  array<string, mixed>  $payload
 */
function barcodeLabels(mixed $test, string $method, string $path = '', array $payload = []): TestResponse
{
    if (! $test->labelAdmin->branchPermissions()->exists()) {
        grantInBranch($test->labelAdmin, $test->branch, SharedPermission::BarcodeLabelView, SharedPermission::BarcodeLabelManage);
    }

    return signInToBranch($test, $test->labelAdmin, $test->branch)->json($method, '/api/printing/barcode-labels'.$path, $payload);
}

it('adds a design with printer line endings and audits it', function () {
    $response = barcodeLabels($this, 'POST', payload: ['code' => 'rack_label', 'name' => 'Rack Label', 'type' => 'label', 'ezpx' => LABEL_DESIGN])
        ->assertCreated()
        ->assertJsonPath('data.code', 'rack_label')
        ->assertJsonPath('data.type', ['value' => 'label', 'label' => 'Label'])
        ->assertJsonPath('data.ezpx', str_replace("\n", "\r\n", LABEL_DESIGN)."\r\n")
        ->assertJsonPath('data.is_in_use', false);

    barcodeLabels($this, 'GET', '/'.$response->json('data.id'))->assertOk()->assertJsonPath('data.name', 'Rack Label');
    expect(AuditLog::where('action', AuditAction::BarcodeLabelCreated)->sole()->new_values)->toMatchArray(['code' => 'rack_label', 'type' => 'label']);
});

it('refuses an invalid design', function (array $invalid, string $field) {
    BarcodeLabel::factory()->create(['code' => 'old_label'])->delete();

    barcodeLabels($this, 'POST', payload: ['code' => 'rack_label', 'name' => 'Rack Label', 'type' => 'label', 'ezpx' => LABEL_DESIGN, ...$invalid])
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors($field);
})->with([
    'code of a deleted design' => [['code' => 'old_label'], 'code'],
    'code with other characters' => [['code' => 'Rack Label'], 'code'],
    'unknown type' => [['type' => 'sticker'], 'type'],
    'no label start' => [['ezpx' => "^W38\nE"], 'ezpx'],
    'no label end' => [['ezpx' => "^W38\n^L\nAB,5,83,1,1,0,0,^V00"], 'ezpx'],
]);

it('prints an edited design from the next print on', function () {
    $this->seed(BarcodeLabelSeeder::class);
    $label = BarcodeLabel::where('code', LabelCode::LabSample)->sole();

    barcodeLabels($this, 'PUT', "/{$label->id}", ['code' => $label->code, 'name' => $label->name, 'type' => 'barcode', 'ezpx' => LABEL_DESIGN])
        ->assertOk()
        ->assertJsonPath('data.is_in_use', true);

    expect(app(LabelRenderer::class)->render(LabelCode::LabSample, ['V00' => '2612280001'], 2))
        ->toBe("^W38\r\n^C2\r\n^L\r\nV00,12,,jl28\r\nAB,5,83,1,1,0,0,2612280001\r\nE\r\n")
        ->and(array_keys(AuditLog::where('action', AuditAction::BarcodeLabelUpdated)->sole()->new_values))->toBe(['ezpx']);
});

it('centres a centred TrueType value on the label, shrinking one too wide for it', function (string $justification, string $value, string $expected) {
    BarcodeLabel::factory()->create([
        'code' => LabelCode::LabSample->value,
        'ezpx' => "^W38\n^L\nV02,18,,{$justification}\nAT,11,116,36,25,0,0,0,0,^V02\nE",
    ]);

    expect(app(LabelRenderer::class)->render(LabelCode::LabSample, ['V02' => $value]))->toContain("\r\n{$expected}\r\n");
})->with([
    'short' => ['jc32', 'TSH', 'AT,143,116,36,25,0,0,0,0,TSH'],
    'too wide' => ['jc32', str_repeat('W', 18), 'AT,23,116,24,17,0,0,0,0,'.str_repeat('W', 18)],
    'not centred in the design' => ['jl32', 'TSH', 'AT,11,116,36,25,0,0,0,0,TSH'],
]);

it('keeps the code of a printed design and never deletes it', function () {
    $label = BarcodeLabel::factory()->create(['code' => LabelCode::BloodBagPatient->value]);

    barcodeLabels($this, 'PUT', "/{$label->id}", ['code' => 'renamed', 'name' => $label->name, 'type' => 'label', 'ezpx' => LABEL_DESIGN])
        ->assertJsonValidationErrors(['code' => 'This design is used for printing, so its code cannot change.']);
    barcodeLabels($this, 'DELETE', "/{$label->id}")->assertConflict()->assertJsonPath('code', 'BARCODE_LABEL_IN_USE');

    expect($label->fresh()->code)->toBe('bb_bag_label');
});

it('soft-deletes and audits a design that is not printed', function () {
    $label = BarcodeLabel::factory()->create();

    barcodeLabels($this, 'DELETE', "/{$label->id}")->assertNoContent();

    $this->assertSoftDeleted($label);
    expect(AuditLog::where('action', AuditAction::BarcodeLabelDeleted)->sole()->old_values)->toMatchArray(['code' => $label->code]);
});

it('lists designs filtered by search and type', function () {
    BarcodeLabel::factory()->create(['code' => 'tube', 'name' => 'Tube Sticker', 'type' => 'barcode']);
    BarcodeLabel::factory()->create(['code' => 'bag', 'name' => 'Bag Label']);
    $codes = fn (string $query) => barcodeLabels($this, 'GET', "?{$query}")->assertOk()->json('data.*.code');

    expect($codes(''))->toBe(['bag', 'tube'])
        ->and($codes('filter[search]=Sticker'))->toBe(['tube'])
        ->and($codes('filter[type]=label'))->toBe(['bag']);
});

it('needs the manage permission to change designs', function () {
    grantInBranch($this->labelAdmin, $this->branch, SharedPermission::BarcodeLabelView);
    $label = BarcodeLabel::factory()->create();
    $payload = ['code' => $label->code, 'name' => 'Renamed', 'type' => 'label', 'ezpx' => LABEL_DESIGN];

    barcodeLabels($this, 'GET')->assertOk();
    barcodeLabels($this, 'POST', payload: [...$payload, 'code' => 'new'])->assertForbidden();
    barcodeLabels($this, 'PUT', "/{$label->id}", $payload)->assertForbidden();
    barcodeLabels($this, 'DELETE', "/{$label->id}")->assertForbidden();
});

it('needs the view permission to see designs', function () {
    grantInBranch($this->labelAdmin, $this->branch, SharedPermission::SmsLogView);
    $label = BarcodeLabel::factory()->create();

    barcodeLabels($this, 'GET')->assertForbidden();
    barcodeLabels($this, 'GET', "/{$label->id}")->assertForbidden();
});

it('seeds every design the application prints and leaves edited ones alone', function () {
    $this->seed(BarcodeLabelSeeder::class);
    BarcodeLabel::where('code', LabelCode::LabSample)->sole()->update(['name' => 'Edited']);
    $this->seed(BarcodeLabelSeeder::class);

    expect(BarcodeLabel::whereIn('code', LabelCode::cases())->count())->toBe(count(LabelCode::cases()))
        ->and(BarcodeLabel::where('code', LabelCode::LabSample)->sole()->name)->toBe('Edited');
});

it('says which design is missing', function () {
    app(LabelRenderer::class)->render(LabelCode::LabSample, []);
})->throws(LabelDesignNotFound::class, 'lab_sample_label');

<?php

use Modules\Shared\Auth\Models\User;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Notification\Models\SmsLog;
use Modules\Shared\Rbac\Enums\SharedPermission;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->staff = User::factory()->create();
});

it('lists the session branch\'s SMS newest first, with why one failed', function () {
    grantInBranch($this->staff, $this->branch, SharedPermission::SmsLogView);
    $older = SmsLog::factory()->sent()->create(['branch_id' => $this->branch->id, 'created_at' => now()->subHour()]);
    $failed = SmsLog::factory()->failed('417', 'Insufficient balance')->create([
        'branch_id' => $this->branch->id, 'phone' => '01712345678', 'purpose' => 'sh.billing.invoice_confirmation',
        'subject_type' => 'sh.billing', 'subject_id' => 7, 'subject_label' => 'INV-2026-000123',
    ]);
    SmsLog::factory()->create(['branch_id' => Branch::factory()->create()->id]);

    signInToBranch($this, $this->staff, $this->branch)
        ->getJson('/api/notifications/sms-logs')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $failed->id)
        ->assertJsonPath('data.0.phone', '01712345678')
        ->assertJsonPath('data.0.purpose', 'sh.billing.invoice_confirmation')
        ->assertJsonPath('data.0.subject', ['type' => 'sh.billing', 'id' => 7, 'label' => 'INV-2026-000123'])
        ->assertJsonPath('data.0.status', 'failed')
        ->assertJsonPath('data.0.error_code', '417')
        ->assertJsonPath('data.0.error_message', 'Insufficient balance')
        ->assertJsonPath('data.1.id', $older->id);
});

it('finds an SMS by its invoice no or phone', function (string $search) {
    grantInBranch($this->staff, $this->branch, SharedPermission::SmsLogView);
    $match = SmsLog::factory()->create(['branch_id' => $this->branch->id, 'phone' => '01812345678', 'subject_label' => 'INV-2026-000123']);
    SmsLog::factory()->create(['branch_id' => $this->branch->id, 'phone' => '01912345678', 'subject_label' => 'INV-2026-000999']);

    signInToBranch($this, $this->staff, $this->branch)
        ->getJson("/api/notifications/sms-logs?filter[search]={$search}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $match->id);
})->with(['invoice no' => '000123', 'phone' => '01812']);

it('returns 403 FORBIDDEN without the SMS log permission', function () {
    grantInBranch($this->staff, $this->branch, SharedPermission::BillingView);

    signInToBranch($this, $this->staff, $this->branch)
        ->getJson('/api/notifications/sms-logs')
        ->assertForbidden()
        ->assertJson(['code' => 'FORBIDDEN']);
});

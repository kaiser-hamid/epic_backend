<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Branch\Models\Branch;
use Modules\Shared\Files\Models\StoredFile;
use Modules\Shared\Printing\Models\PrintLog;
use Modules\Shared\Rbac\Enums\SharedPermission;

beforeEach(function () {
    $this->branch = Branch::factory()->create();
    $this->cashier = User::factory()->create();
    grantInBranch($this->cashier, $this->branch, SharedPermission::BillingView);

    $this->billing = Billing::factory()->create(['branch_id' => $this->branch->id]);

    $this->open = fn () => signInToBranch($this, $this->cashier, $this->branch)
        ->getJson("/api/billing/invoices/{$this->billing->id}/prescription");
});

/**
 * Puts a photo on the files disk and links it to the bill at `$position`.
 */
function attachPrescriptionPhoto(Billing $billing, UploadedFile $photo, int $position): void
{
    $path = "prescription/test/{$position}.{$photo->extension()}";
    Storage::disk(StoredFile::DISK)->put($path, $photo->getContent());
    $file = StoredFile::create([
        'path' => $path,
        'mime_type' => $photo->getMimeType(),
        'size' => $photo->getSize(),
        'uploaded_by' => User::factory()->create()->id,
    ]);
    $billing->documents()->attach($file->id, ['position' => $position]);
}

it('opens the prescription photos as a PDF, one page per photo, without logging a print', function () {
    attachPrescriptionPhoto($this->billing, UploadedFile::fake()->image('page-1.jpg', 1600, 900), 1);
    attachPrescriptionPhoto($this->billing, UploadedFile::fake()->image('page-2.png', 900, 1600), 2);

    $response = ($this->open)()
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', "inline; filename=\"RX-{$this->billing->invoice_no}.pdf\"");

    expect(preg_match_all('#/Type\s*/Page\b(?!s)#', $response->getContent()))->toBe(2)
        ->and(PrintLog::count())->toBe(0);
});

it('answers PRESCRIPTION_NOT_FOUND for a bill without photos', function () {
    ($this->open)()->assertNotFound()->assertJson(['code' => 'PRESCRIPTION_NOT_FOUND']);
});

it('does not show another branch\'s prescription', function () {
    attachPrescriptionPhoto($this->billing, UploadedFile::fake()->image('page-1.jpg', 1600, 900), 1);
    $this->billing->update(['branch_id' => Branch::factory()->create()->id]);

    ($this->open)()->assertForbidden();
});

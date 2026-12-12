<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\InvoiceLineNameData;
use Modules\Shared\Billing\Data\UpdateInvoiceData;
use Modules\Shared\Billing\Enums\BillingStatus;
use Modules\Shared\Billing\Enums\InvoiceChangeKind;
use Modules\Shared\Billing\Exceptions\InvoiceIsCancelled;
use Modules\Shared\Billing\Models\Billing;
use Modules\Shared\Billing\Models\BillingItem;
use Modules\Shared\Billing\Models\BillingReferral;
use Modules\Shared\Billing\Queries\ShowInvoice;
use Spatie\LaravelData\Optional;

/**
 * Order Update: changes an issued bill's remarks, its marketing staff reference and the proxy exam names of its lines.
 * Nothing that prices the bill changes, and the exam master is never touched: a proxy name belongs to the line only
 * (trimmed; blank, or the catalog name itself, clears it). Only what changed is saved. A save that changes something
 * adds one row to the bill's history and one audit entry with the old and new values; one that changes nothing writes
 * neither. A cancelled bill can't be changed.
 */
final class UpdateInvoice
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ShowInvoice $showInvoice,
    ) {}

    /**
     * @throws InvoiceIsCancelled
     * @throws ValidationException when a line is not on this bill
     */
    public function handle(User $actor, Billing $billing, UpdateInvoiceData $data): Billing
    {
        DB::transaction(fn () => $this->update($actor, $billing->id, $data));

        return $this->showInvoice->withHistory($billing->refresh());
    }

    /**
     * @throws InvoiceIsCancelled
     * @throws ValidationException
     */
    private function update(User $actor, int $billingId, UpdateInvoiceData $data): void
    {
        $billing = Billing::query()->lockForUpdate()->findOrFail($billingId);

        if ($billing->status === BillingStatus::Cancelled) {
            throw new InvoiceIsCancelled;
        }

        $old = [];
        $new = [];

        if (! $data->remarks instanceof Optional) {
            $remarks = $this->clean($data->remarks);

            if ($remarks !== $billing->remarks) {
                $old['remarks'] = $billing->remarks;
                $new['remarks'] = $remarks;
                $billing->update(['remarks' => $remarks]);
            }
        }

        if (! $data->referredByStaffId instanceof Optional) {
            $referral = BillingReferral::query()->where('billing_id', $billingId)->lockForUpdate()->firstOrFail();

            if ($data->referredByStaffId !== $referral->referred_by_staff_id) {
                $old['referred_by_staff_id'] = $referral->referred_by_staff_id;
                $new['referred_by_staff_id'] = $data->referredByStaffId;
                $referral->update(['referred_by_staff_id' => $data->referredByStaffId]);
            }
        }

        if (! $data->items instanceof Optional) {
            [$oldLines, $newLines] = $this->renameLines($billingId, $data->items);

            if ($newLines !== []) {
                $old['items'] = $oldLines;
                $new['items'] = $newLines;
            }
        }

        if ($new === []) {
            return;
        }

        $billing->changes()->create([
            'branch_id' => $billing->branch_id,
            'kind' => InvoiceChangeKind::OrderUpdated,
            'reason' => $this->clean($data->reason),
            'details' => ['old' => $old, 'new' => $new],
            'created_by' => $actor->id,
        ]);

        $this->auditLogger->record(AuditAction::InvoiceUpdated, $billing, $old, $new, $actor);
    }

    /**
     * Saves the lines whose proxy name changed and returns their old and new names, in the order sent.
     *
     * @param  list<InvoiceLineNameData>  $lines
     * @return array{0: list<array{id: int, catalog_name: string, proxy_name: string|null}>, 1: list<array{id: int, catalog_name: string, proxy_name: string|null}>}
     *
     * @throws ValidationException
     */
    private function renameLines(int $billingId, array $lines): array
    {
        /** @var Collection<int, BillingItem> $items */
        $items = BillingItem::query()
            ->where('billing_id', $billingId)
            ->lockForUpdate()
            ->get()
            ->load('testItem')
            ->keyBy('id');

        $old = [];
        $new = [];

        foreach ($lines as $index => $line) {
            $item = $items->get($line->id) ?? throw ValidationException::withMessages([
                "items.{$index}.id" => 'This line is not on this invoice.',
            ]);

            $proxyName = $this->clean($line->proxyName);
            $proxyName = $proxyName === $item->testItem->name ? null : $proxyName;

            if ($proxyName === $item->proxy_name) {
                continue;
            }

            $old[] = ['id' => $item->id, 'catalog_name' => $item->testItem->name, 'proxy_name' => $item->proxy_name];
            $new[] = ['id' => $item->id, 'catalog_name' => $item->testItem->name, 'proxy_name' => $proxyName];
            $item->update(['proxy_name' => $proxyName]);
        }

        return [$old, $new];
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}

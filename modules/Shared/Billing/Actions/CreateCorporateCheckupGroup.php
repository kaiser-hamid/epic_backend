<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\CorporateCheckupGroupData;
use Modules\Shared\Billing\Exceptions\CollectionItemMissing;
use Modules\Shared\Billing\Exceptions\CollectionItemsMismatch;
use Modules\Shared\Billing\Models\Corporate;
use Modules\Shared\Billing\Models\CorporateCheckupGroup;
use Modules\Shared\Billing\Queries\ShowCorporateCheckupGroup;
use Modules\Shared\Billing\Services\CorporateCheckupGroupNames;
use Modules\Shared\Billing\Services\HealthPackageComposition;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Adds an exam group to a company's checkup (Marketing > Corporate Checkups), for every branch: its exams, the needles
 * and containers they need, its price and delivery hours, composed like a health package (`HealthPackageComposition`),
 * named uniquely within the company. Its employees can be billed it straight away while it is active. Each Add form
 * carries an idempotency key (kept on the group): a resubmission returns the group already saved.
 */
final class CreateCorporateCheckupGroup
{
    public function __construct(
        private readonly HealthPackageComposition $composition,
        private readonly CorporateCheckupGroupNames $names,
        private readonly AuditLogger $auditLogger,
        private readonly IdempotencyGuard $idempotency,
        private readonly ShowCorporateCheckupGroup $showGroup,
    ) {}

    /**
     * @throws ValidationException
     * @throws CollectionItemsMismatch
     * @throws CollectionItemMissing
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, Corporate $corporate, CorporateCheckupGroupData $data): CorporateCheckupGroup
    {
        $idempotencyKey = $data->idempotencyKey
            ?? throw ValidationException::withMessages(['idempotency_key' => 'The form has no idempotency key; reload it.']);

        return $this->idempotency->once(
            'sh.corporate_checkup_group.create',
            $actor->id,
            $idempotencyKey,
            ['corporate_id' => $corporate->id, ...Arr::except($data->toArray(), 'idempotency_key')],
            fn (): CorporateCheckupGroup => $this->showGroup->get($this->create($actor, $corporate, $data, $idempotencyKey)),
        );
    }

    /**
     * @throws ValidationException
     * @throws CollectionItemsMismatch
     * @throws CollectionItemMissing
     */
    private function create(User $actor, Corporate $corporate, CorporateCheckupGroupData $data, string $idempotencyKey): CorporateCheckupGroup
    {
        $saved = CorporateCheckupGroup::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($saved !== null) {
            return $saved;
        }

        $lines = $this->composition->lines($data->items);
        $this->composition->checkLines($lines, $data->isActive, $data->packagePrice, [
            'name' => $this->names->error($corporate, null, $data->name),
        ]);

        try {
            return DB::transaction(function () use ($actor, $corporate, $data, $idempotencyKey, $lines): CorporateCheckupGroup {
                $group = CorporateCheckupGroup::create([
                    'corporate_id' => $corporate->id,
                    'name' => trim($data->name),
                    'package_price' => $data->packagePrice,
                    'delivery_hours' => $data->deliveryHours,
                    'is_active' => $data->isActive,
                    'idempotency_key' => $idempotencyKey,
                    'created_by' => $actor->id,
                ]);

                $this->composition->saveItems($group, $lines);

                $this->auditLogger->record(AuditAction::CorporateCheckupGroupCreated, $group, newValues: [
                    ...$group->only(['corporate_id', 'name', 'package_price', 'delivery_hours', 'is_active']),
                    'items' => array_map(fn (array $line): array => ['test_item_id' => $line['item']->id, 'quantity' => $line['quantity']], $lines),
                ]);

                return $group;
            });
        } catch (UniqueConstraintViolationException) {
            return CorporateCheckupGroup::query()->where('idempotency_key', $idempotencyKey)->first()
                ?? throw ValidationException::withMessages(['name' => CorporateCheckupGroupNames::TAKEN]);
        }
    }
}

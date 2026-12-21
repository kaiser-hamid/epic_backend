<?php

namespace Modules\Shared\TestCatalog\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;
use Modules\Shared\TestCatalog\Data\ConsumableData;
use Modules\Shared\TestCatalog\Exceptions\ExamCodesExhausted;
use Modules\Shared\TestCatalog\Exceptions\MasterCodesExhausted;
use Modules\Shared\TestCatalog\Exceptions\ServiceChargesDepartmentMissing;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\ConsumableAttributes;

/**
 * Adds a consumable, a needle, tube or container (Diagnostic System > Configuration > Consumables), under Service
 * Charges. Its code is generated from its role (`C0001`, `NDL011`) unless a needle's free reserved code was picked (see
 * `ConsumableAttributes`). An active one can be added to bills straight away. Each Add form carries an idempotency
 * key (kept on the item): a resubmission returns the item already saved.
 */
final class CreateConsumable
{
    public function __construct(
        private readonly ConsumableAttributes $attributes,
        private readonly AuditLogger $auditLogger,
        private readonly IdempotencyGuard $idempotency,
    ) {}

    /**
     * @throws ValidationException
     * @throws ExamCodesExhausted
     * @throws MasterCodesExhausted
     * @throws ServiceChargesDepartmentMissing
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, ConsumableData $data): TestItem
    {
        $idempotencyKey = $data->idempotencyKey
            ?? throw ValidationException::withMessages(['idempotency_key' => 'The form has no idempotency key; reload it.']);

        return $this->idempotency->once(
            'sh.consumable.create',
            $actor->id,
            $idempotencyKey,
            Arr::except($data->toArray(), 'idempotency_key'),
            fn (): TestItem => $this->create($data, $idempotencyKey),
        );
    }

    /**
     * @throws ValidationException
     * @throws ExamCodesExhausted
     * @throws MasterCodesExhausted
     * @throws ServiceChargesDepartmentMissing
     */
    private function create(ConsumableData $data, string $idempotencyKey): TestItem
    {
        $saved = TestItem::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($saved !== null) {
            return $saved;
        }

        try {
            return DB::transaction(function () use ($data, $idempotencyKey): TestItem {
                $item = new TestItem;
                $this->attributes->fill($item, $data);
                $item->idempotency_key = $idempotencyKey;
                $item->save();

                $this->auditLogger->record(AuditAction::TestItemCreated, $item, newValues: $item->getAttributes());

                return $item;
            });
        } catch (UniqueConstraintViolationException $exception) {
            return TestItem::query()->where('idempotency_key', $idempotencyKey)->first() ?? throw $exception;
        }
    }
}

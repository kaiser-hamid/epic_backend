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
use Modules\Shared\TestCatalog\Data\UrgentDeliveryItemData;
use Modules\Shared\TestCatalog\Exceptions\ServiceChargesDepartmentMissing;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\UrgentDeliveryItemAttributes;

/**
 * Adds an urgent delivery item (Diagnostic System > Configuration > Urgent Delivery) under Service Charges, coded
 * from its rate (`DC050`, see `UrgentDeliveryItemAttributes`). An active one can be billed straight away. Each Add
 * form carries an idempotency key (kept on the item): a resubmission returns the item already saved.
 */
final class CreateUrgentDeliveryItem
{
    public function __construct(
        private readonly UrgentDeliveryItemAttributes $attributes,
        private readonly AuditLogger $auditLogger,
        private readonly IdempotencyGuard $idempotency,
    ) {}

    /**
     * @throws ValidationException
     * @throws ServiceChargesDepartmentMissing
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, UrgentDeliveryItemData $data): TestItem
    {
        $idempotencyKey = $data->idempotencyKey
            ?? throw ValidationException::withMessages(['idempotency_key' => 'The form has no idempotency key; reload it.']);

        return $this->idempotency->once(
            'sh.urgent_delivery_item.create',
            $actor->id,
            $idempotencyKey,
            Arr::except($data->toArray(), 'idempotency_key'),
            fn (): TestItem => $this->create($data, $idempotencyKey),
        );
    }

    /**
     * @throws ValidationException
     * @throws ServiceChargesDepartmentMissing
     */
    private function create(UrgentDeliveryItemData $data, string $idempotencyKey): TestItem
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

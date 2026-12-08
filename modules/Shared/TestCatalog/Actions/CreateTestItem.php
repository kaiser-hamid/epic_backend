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
use Modules\Shared\TestCatalog\Data\TestItemData;
use Modules\Shared\TestCatalog\Exceptions\ExamCodesExhausted;
use Modules\Shared\TestCatalog\Models\TestItem;
use Modules\Shared\TestCatalog\Services\TestItemAttributes;

/**
 * Adds a test item to the catalog (Diagnostic System > Configuration > Exams). An active item can be billed straight
 * away. Its code is generated from the department unless a free reserved code was picked (see `TestItemAttributes`).
 * Each Add exam form carries an idempotency key (kept on the item): a double click or resubmission returns the
 * item already saved instead of adding a second one.
 */
final class CreateTestItem
{
    public function __construct(
        private readonly TestItemAttributes $attributes,
        private readonly AuditLogger $auditLogger,
        private readonly IdempotencyGuard $idempotency,
    ) {}

    /**
     * @throws ValidationException
     * @throws ExamCodesExhausted
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, TestItemData $data): TestItem
    {
        $idempotencyKey = $data->idempotencyKey
            ?? throw ValidationException::withMessages(['idempotency_key' => 'The form has no idempotency key; reload it.']);

        return $this->idempotency->once(
            'sh.test_item.create',
            $actor->id,
            $idempotencyKey,
            Arr::except($data->toArray(), 'idempotency_key'),
            fn (): TestItem => $this->create($data, $idempotencyKey),
        );
    }

    /**
     * Runs once per form at a time (see IdempotencyGuard); a resubmitted form finds its item already saved.
     *
     * @throws ValidationException
     * @throws ExamCodesExhausted
     */
    private function create(TestItemData $data, string $idempotencyKey): TestItem
    {
        $saved = $this->savedUnderKey($idempotencyKey);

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

                return $item->load(['department', 'container']);
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $this->savedUnderKey($idempotencyKey) ?? throw $exception;
        }
    }

    private function savedUnderKey(string $idempotencyKey): ?TestItem
    {
        return TestItem::query()->where('idempotency_key', $idempotencyKey)->first()?->load(['department', 'container']);
    }
}

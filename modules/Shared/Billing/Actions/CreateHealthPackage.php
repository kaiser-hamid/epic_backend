<?php

namespace Modules\Shared\Billing\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Audit\Contracts\AuditLogger;
use Modules\Shared\Audit\Enums\AuditAction;
use Modules\Shared\Auth\Models\User;
use Modules\Shared\Billing\Data\HealthPackageData;
use Modules\Shared\Billing\Exceptions\CollectionItemMissing;
use Modules\Shared\Billing\Exceptions\CollectionItemsMismatch;
use Modules\Shared\Billing\Models\HealthPackage;
use Modules\Shared\Billing\Queries\ShowHealthPackage;
use Modules\Shared\Billing\Services\HealthPackageComposition;
use Modules\Shared\Support\Contracts\IdempotencyGuard;
use Modules\Shared\Support\Exceptions\IdempotencyKeyMismatch;
use Modules\Shared\Support\Exceptions\RequestInProgress;

/**
 * Adds a health package (Marketing > Health Packages) for every branch: its exams, the needles and containers they
 * need, its price and delivery hours (rules: `HealthPackageComposition`). An active one is offered on the Health
 * Package Entry bill straight away. Each Add form carries an idempotency key (kept on the package): a resubmission
 * returns the package already saved.
 */
final class CreateHealthPackage
{
    public function __construct(
        private readonly HealthPackageComposition $composition,
        private readonly AuditLogger $auditLogger,
        private readonly IdempotencyGuard $idempotency,
        private readonly ShowHealthPackage $showHealthPackage,
    ) {}

    /**
     * @throws ValidationException
     * @throws CollectionItemsMismatch
     * @throws CollectionItemMissing
     * @throws IdempotencyKeyMismatch
     * @throws RequestInProgress
     */
    public function handle(User $actor, HealthPackageData $data): HealthPackage
    {
        $idempotencyKey = $data->idempotencyKey
            ?? throw ValidationException::withMessages(['idempotency_key' => 'The form has no idempotency key; reload it.']);

        return $this->idempotency->once(
            'sh.health_package.create',
            $actor->id,
            $idempotencyKey,
            Arr::except($data->toArray(), 'idempotency_key'),
            fn (): HealthPackage => $this->showHealthPackage->get($this->create($actor, $data, $idempotencyKey)),
        );
    }

    /**
     * @throws ValidationException
     * @throws CollectionItemsMismatch
     * @throws CollectionItemMissing
     */
    private function create(User $actor, HealthPackageData $data, string $idempotencyKey): HealthPackage
    {
        $saved = HealthPackage::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($saved !== null) {
            return $saved;
        }

        $lines = $this->composition->check(null, $data);

        try {
            return DB::transaction(function () use ($actor, $data, $idempotencyKey, $lines): HealthPackage {
                $package = HealthPackage::create([
                    'name' => trim($data->name),
                    'gender' => $data->gender,
                    'package_price' => $data->packagePrice,
                    'delivery_hours' => $data->deliveryHours,
                    'is_active' => $data->isActive,
                    'idempotency_key' => $idempotencyKey,
                    'created_by' => $actor->id,
                ]);

                $this->composition->saveItems($package, $lines);

                $this->auditLogger->record(AuditAction::HealthPackageCreated, $package, newValues: [
                    ...$package->only(['name', 'gender', 'package_price', 'delivery_hours', 'is_active']),
                    'items' => array_map(fn (array $line): array => ['test_item_id' => $line['item']->id, 'quantity' => $line['quantity']], $lines),
                ]);

                return $package;
            });
        } catch (UniqueConstraintViolationException $exception) {
            return HealthPackage::query()->where('idempotency_key', $idempotencyKey)->first()
                ?? throw ValidationException::withMessages(['name' => 'Another package already has this name.']);
        }
    }
}

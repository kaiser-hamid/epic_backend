<?php

namespace Modules\Shared\TestCatalog\Data;

use Modules\Shared\TestCatalog\Enums\ConsumableType;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A consumable: a tube or a needle (`POST` / `PUT catalog/consumables[/{id}]`), all fields every time. Its type gives
 * its code prefix (`CNT`, `NDL`), so it is set on create and an update must send it unchanged. `is_child` marks the
 * child (butterfly) needle; a tube is never a child one. The rules are checked by `ConsumableAttributes`.
 *
 * - `code` (create only): left out to generate the type's next code (`CNT003`, `NDL011`), or one of its free
 *   reserved codes (`NDL100`). Ignored on update: the code never changes.
 * - `idempotency_key` (create only, required there): one UUID per Add form.
 * - `rate` is integer paisa.
 */
#[MapName(SnakeCaseMapper::class)]
final class ConsumableData extends Data
{
    public function __construct(
        #[Max(255)]
        public string $name,
        public ConsumableType $consumableType,
        public bool $isChild,
        #[Between(0, 100_000_000)]
        public int $rate,
        public bool $isActive,
        #[Max(30), Regex('/^[A-Za-z0-9][A-Za-z0-9\-_.\/]*$/')]
        public ?string $code = null,
        #[Uuid]
        public ?string $idempotencyKey = null,
    ) {}
}

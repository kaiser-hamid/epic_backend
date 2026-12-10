<?php

namespace Modules\Shared\TestCatalog\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\MultipleOf;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * An urgent delivery item (`POST` / `PUT catalog/urgent-delivery-items[/{id}]`), all fields every time. The rate is
 * whole taka in paisa (`5000` = 50 tk): it makes the item's code (`DC050`), so it is set on create and an update
 * must send it unchanged. `urgent_max_lines` null = no upper limit. `idempotency_key` (create only, required there):
 * one UUID per Add form. The cross-field rules are checked by `UrgentDeliveryItemAttributes`.
 */
#[MapName(SnakeCaseMapper::class)]
final class UrgentDeliveryItemData extends Data
{
    public function __construct(
        #[Max(255)]
        public string $name,
        #[Between(100, 99_900), MultipleOf(100)]
        public int $rate,
        #[Between(1, 99)]
        public int $urgentMinLines,
        public bool $isActive,
        #[Between(1, 99)]
        public ?int $urgentMaxLines = null,
        #[Uuid]
        public ?string $idempotencyKey = null,
    ) {}
}

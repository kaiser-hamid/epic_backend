<?php

namespace Modules\Shared\TestCatalog\Data;

use Modules\Shared\Patient\Enums\Gender;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Enums\DiscountGroup;
use Modules\Shared\TestCatalog\Enums\NeedleRequirement;
use Modules\Shared\TestCatalog\Enums\TestItemKind;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A test item of the catalog (`POST` / `PUT catalog/test-items[/{id}]`), all fields every time. `code` and `kind`
 * are set on create and never change: an update must send them unchanged. Which fields a kind may set, and the
 * cross-field rules, are checked by `TestItemAttributes`.
 *
 * - Money is integer paisa (`rate`, `old_rate`); rates are basis points (`vat_rate_bp`, `discount_rate_bp`:
 *   1000 = 10 %; a `discount_rate_bp` of 0 = never discounted, null = follows the bill's discount policy).
 * - Exams only: `normal_delivery_hours`, `urgent_delivery_hours`, `gender` and the collection settings
 *   (`container_item_id`, `collect_individually`, `needle`, `collection_count`).
 * - Urgent delivery items only: `urgent_min_lines` (required) and `urgent_max_lines` (null = no upper limit).
 * - Consumables only: `consumable_role` (required).
 */
#[MapName(SnakeCaseMapper::class)]
final class TestItemData extends Data
{
    public function __construct(
        #[Max(30), Regex('/^[A-Za-z0-9][A-Za-z0-9\-_.\/]*$/')]
        public string $code,
        #[Max(255)]
        public string $name,
        public TestItemKind $kind,
        #[Exists('sh_departments', 'id', withoutTrashed: true)]
        public int $departmentId,
        #[Between(0, 100_000_000)]
        public int $rate,
        public bool $isActive,
        #[Max(50)]
        public ?string $shortName = null,
        #[Between(0, 100_000_000)]
        public ?int $oldRate = null,
        #[Between(0, 10_000)]
        public ?int $vatRateBp = null,
        public ?DiscountGroup $discountGroup = null,
        #[Between(0, 10_000)]
        public ?int $discountRateBp = null,
        #[Between(1, 8_760)]
        public ?int $normalDeliveryHours = null,
        #[Between(1, 8_760)]
        public ?int $urgentDeliveryHours = null,
        public ?Gender $gender = null,
        #[Between(1, 99)]
        public ?int $urgentMinLines = null,
        #[Between(1, 99)]
        public ?int $urgentMaxLines = null,
        #[Exists('sh_test_items', 'id', withoutTrashed: true)]
        public ?int $containerItemId = null,
        public bool $collectIndividually = false,
        public NeedleRequirement $needle = NeedleRequirement::None,
        #[Between(1, 10)]
        public int $collectionCount = 1,
        public ?ConsumableRole $consumableRole = null,
    ) {}
}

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
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A test item of the catalog (`POST` / `PUT catalog/test-items[/{id}]`), all fields every time. `code`, `kind` and
 * `department_id` are set on create and never change: an update must send them unchanged. Which fields a kind may
 * set, and the cross-field rules, are checked by `TestItemAttributes`.
 *
 * - `code` on create: left out to generate the department's next code (`BC001`), or one of its free reserved codes
 *   (`BC100`, see `ExamCode`).
 * - `idempotency_key` (create only, required there): one UUID per Add exam form; resubmitting it returns the item
 *   already saved instead of a second one.
 * - Money is integer paisa (`rate`, `old_rate`); `discount_rate_bp` is basis points
 *   (1000 = 10 %; null = follows the bill's discount policy).
 * - `discount_not_allowed` and `discount_rate_bp` = 0 mean the same and are saved in step: either one saves both
 *   (Discount Not Allowed ticked, own discount 0), whatever own discount was sent with the tick.
 * - Exams only: `normal_delivery_hours`, `urgent_delivery_hours`, `gender` and the collection settings
 *   (`container_item_id`, `collect_individually`, `needle`, `collection_count`).
 * - Urgent delivery items only: `urgent_min_lines` (required) and `urgent_max_lines` (null = no upper limit).
 * - Consumables only: `consumable_role` (required).
 */
#[MapName(SnakeCaseMapper::class)]
final class TestItemData extends Data
{
    public function __construct(
        #[Max(255)]
        public string $name,
        public TestItemKind $kind,
        #[Exists('sh_departments', 'id', withoutTrashed: true)]
        public int $departmentId,
        #[Between(0, 100_000_000)]
        public int $rate,
        public bool $isActive,
        #[Max(30), Regex('/^[A-Za-z0-9][A-Za-z0-9\-_.\/]*$/')]
        public ?string $code = null,
        #[Uuid]
        public ?string $idempotencyKey = null,
        #[Max(50)]
        public ?string $shortName = null,
        #[Between(0, 100_000_000)]
        public ?int $oldRate = null,
        public ?DiscountGroup $discountGroup = null,
        #[Between(0, 10_000)]
        public ?int $discountRateBp = null,
        public bool $discountNotAllowed = false,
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

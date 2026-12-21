<?php

namespace Modules\Shared\TestCatalog\Services;

use Modules\Shared\Numbering\Contracts\NumberGenerator;
use Modules\Shared\TestCatalog\Enums\ConsumableRole;
use Modules\Shared\TestCatalog\Exceptions\ExamCodesExhausted;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\ReservedExamNumber;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Test item codes: a prefix, then three digits. An exam's prefix is its department's two-letter numbering code
 * (`BC001`); a needle's is its role's three letters (`NDL011`, `ConsumableRole::codePrefix()`; containers take a
 * four-digit `MasterCode` instead, `C0001`); urgent delivery items use `DC` + their rate instead
 * (`UrgentDeliveryItemAttributes`). Generated codes take the prefix's own counter
 * (from 001), skipping the reserved numbers (`sh_reserve_exam_codes`, the same for every prefix) and codes already in
 * use (seeded items, counters cleared by `data:reset`). A reserved code (`BC100`) is only ever picked by hand. Call it
 * inside the caller's transaction so a rolled-back item gives its number back.
 */
final class ExamCode
{
    public const SEQUENCE = 'sh.test_item';

    public const CONSUMABLE_SEQUENCE = 'sh.consumable';

    /**
     * The prefix of urgent delivery item codes (`DC050`).
     */
    public const string URGENT_DELIVERY_PREFIX = 'DC';

    private const int LAST_NUMBER = 999;

    public function __construct(private readonly NumberGenerator $numbers) {}

    /**
     * The prefixes of items not coded by a department. A department's numbering code may not be one of them, so its
     * exam codes never clash with theirs.
     *
     * @return list<string>
     */
    public static function itemPrefixes(): array
    {
        $consumablePrefixes = array_map(fn (ConsumableRole $role): string => $role->codePrefix(), ConsumableRole::cases());

        return array_values(array_unique([self::URGENT_DELIVERY_PREFIX, ...$consumablePrefixes]));
    }

    /**
     * @throws ExamCodesExhausted
     */
    public function next(Department $department): string
    {
        return $this->generate(self::SEQUENCE, (string) $department->id, $department->numbering_code, $department->name);
    }

    /**
     * @throws ExamCodesExhausted
     */
    public function nextConsumable(ConsumableRole $role): string
    {
        $prefix = $role->codePrefix();

        return $this->generate(self::CONSUMABLE_SEQUENCE, $prefix, $prefix, $role->label());
    }

    /**
     * The prefix's reserved codes no item has taken yet (deleted items included), in number order.
     *
     * @return list<string>
     */
    public function freeReservedCodes(string $prefix): array
    {
        $codes = array_map(fn (string $number): string => $prefix.$number, $this->reservedNumbers());

        $taken = TestItem::withTrashed()
            ->whereIn('code', $codes)
            ->pluck('code')
            ->all();

        return array_values(array_diff($codes, $taken));
    }

    public function isFreeReservedCode(string $prefix, string $code): bool
    {
        return in_array(mb_strtoupper($code), $this->freeReservedCodes($prefix), true);
    }

    public function isTaken(string $code): bool
    {
        return TestItem::withTrashed()->whereRaw('upper(code) = ?', [mb_strtoupper($code)])->exists();
    }

    /**
     * @throws ExamCodesExhausted
     */
    private function generate(string $sequence, string $scope, string $prefix, string $name): string
    {
        $reserved = $this->reservedNumbers();

        do {
            $value = $this->numbers->next($sequence, $scope);

            if ($value > self::LAST_NUMBER) {
                throw new ExamCodesExhausted($name);
            }

            $number = str_pad((string) $value, 3, '0', STR_PAD_LEFT);
            $code = $prefix.$number;
        } while (in_array($number, $reserved, true) || $this->isTaken($code));

        return $code;
    }

    /**
     * @return list<string>
     */
    private function reservedNumbers(): array
    {
        /** @var list<string> */
        return ReservedExamNumber::query()->orderBy('number')->pluck('number')->all();
    }
}

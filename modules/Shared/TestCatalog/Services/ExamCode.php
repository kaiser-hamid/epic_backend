<?php

namespace Modules\Shared\TestCatalog\Services;

use Modules\Shared\Numbering\Contracts\NumberGenerator;
use Modules\Shared\TestCatalog\Exceptions\ExamCodesExhausted;
use Modules\Shared\TestCatalog\Models\Department;
use Modules\Shared\TestCatalog\Models\ReservedExamNumber;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Test item codes, e.g. `BC001`: the department's two-letter numbering code, then three digits. Generated codes
 * take the department's own counter (from 001), skipping the reserved numbers (`sh_reserve_exam_codes`, the same
 * in every department) and codes already in use (seeded items, counters cleared by `data:reset`). A reserved code
 * (`BC100`) is only ever picked by hand. Call it inside the caller's transaction so a rolled-back item gives its
 * number back.
 */
final class ExamCode
{
    public const SEQUENCE = 'sh.test_item';

    private const int LAST_NUMBER = 999;

    public function __construct(private readonly NumberGenerator $numbers) {}

    /**
     * @throws ExamCodesExhausted
     */
    public function next(Department $department): string
    {
        $reserved = $this->reservedNumbers();

        do {
            $value = $this->numbers->next(self::SEQUENCE, (string) $department->id);

            if ($value > self::LAST_NUMBER) {
                throw new ExamCodesExhausted($department->name);
            }

            $number = str_pad((string) $value, 3, '0', STR_PAD_LEFT);
            $code = $department->numbering_code.$number;
        } while (in_array($number, $reserved, true) || $this->isTaken($code));

        return $code;
    }

    /**
     * The department's reserved codes no item has taken yet (deleted items included), in number order.
     *
     * @return list<string>
     */
    public function freeReservedCodes(Department $department): array
    {
        $codes = array_map(fn (string $number): string => $department->numbering_code.$number, $this->reservedNumbers());

        $taken = TestItem::withTrashed()
            ->whereIn('code', $codes)
            ->pluck('code')
            ->all();

        return array_values(array_diff($codes, $taken));
    }

    public function isFreeReservedCode(Department $department, string $code): bool
    {
        return in_array(mb_strtoupper($code), $this->freeReservedCodes($department), true);
    }

    public function isTaken(string $code): bool
    {
        return TestItem::withTrashed()->whereRaw('upper(code) = ?', [mb_strtoupper($code)])->exists();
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

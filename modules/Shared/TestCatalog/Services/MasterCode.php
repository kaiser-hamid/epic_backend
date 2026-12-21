<?php

namespace Modules\Shared\TestCatalog\Services;

use Modules\Shared\Numbering\Contracts\NumberGenerator;
use Modules\Shared\TestCatalog\Exceptions\MasterCodesExhausted;
use Modules\Shared\TestCatalog\Models\SampleType;
use Modules\Shared\TestCatalog\Models\TestItem;

/**
 * Codes of the lab setup masters, like the legacy ones (container `C1002`): one letter, then four digits from the
 * letter's own counter, skipping codes already in use (seeded rows, counters cleared by `data:reset`). `S` sample
 * types (`S0001`), `C` containers (`C0001`); `T` is kept for report templates. Never picked by hand, never changed.
 * Call it inside the caller's transaction so a rolled-back row gives its number back.
 */
final class MasterCode
{
    public const string SAMPLE_TYPE = 'S';

    public const string CONTAINER = 'C';

    public const string TEMPLATE = 'T';

    private const string SEQUENCE = 'sh.master_code';

    private const int LAST_NUMBER = 9999;

    public function __construct(private readonly NumberGenerator $numbers) {}

    /**
     * @throws MasterCodesExhausted
     */
    public function nextSampleType(): string
    {
        return $this->generate(self::SAMPLE_TYPE, fn (string $code): bool => SampleType::query()->where('code', $code)->exists());
    }

    /**
     * @throws MasterCodesExhausted
     */
    public function nextContainer(): string
    {
        return $this->generate(self::CONTAINER, fn (string $code): bool => TestItem::withTrashed()->where('code', $code)->exists());
    }

    /**
     * @param  callable(string): bool  $isTaken
     *
     * @throws MasterCodesExhausted
     */
    private function generate(string $prefix, callable $isTaken): string
    {
        do {
            $value = $this->numbers->next(self::SEQUENCE, $prefix);

            if ($value > self::LAST_NUMBER) {
                throw new MasterCodesExhausted($prefix);
            }

            $code = $prefix.str_pad((string) $value, 4, '0', STR_PAD_LEFT);
        } while ($isTaken($code));

        return $code;
    }
}

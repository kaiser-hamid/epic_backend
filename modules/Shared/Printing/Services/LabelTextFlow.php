<?php

namespace Modules\Shared\Printing\Services;

/**
 * Breaks a comma-separated text over the lines of a label. Lines break after a whole item, or between words when an
 * item is too long for that. A text too long for the lines gets longer lines (the caller prints them smaller), one
 * character at a time, so it is never smaller than it has to be. A text too long even for the longest lines is cut and
 * ends in `...`.
 */
final class LabelTextFlow
{
    private const string CUT_MARK = '...';

    /**
     * @param  non-empty-list<int>  $lengths  characters each line holds at the design's font size
     * @param  int  $maxExtra  characters each line can gain by printing smaller
     * @return array{lines: list<string>, extra: int} a line per length, and the characters each line gained
     */
    public function fit(string $text, array $lengths, int $maxExtra): array
    {
        for ($extra = 0; $extra <= $maxExtra; $extra++) {
            $longer = array_map(fn (int $length): int => $length + $extra, $lengths);
            $lines = $this->break($text, $longer, ',') ?? $this->break($text, $longer, ', ');

            if ($lines !== null) {
                return ['lines' => $lines, 'extra' => $extra];
            }
        }

        return ['lines' => $this->cut($text, array_map(fn (int $length): int => $length + $maxExtra, $lengths)), 'extra' => $maxExtra];
    }

    /**
     * @param  non-empty-list<int>  $lengths
     * @param  string  $breakAt  the characters a line may break at; the one it breaks at is dropped
     * @return list<string>|null null when the text does not fit
     */
    private function break(string $text, array $lengths, string $breakAt): ?array
    {
        $lines = [];
        foreach ($lengths as $length) {
            if (mb_strlen($text) <= $length) {
                $lines[] = $text;
                $text = '';

                continue;
            }

            $position = $this->lastBreak(mb_substr($text, 0, $length + 1), $breakAt);
            if ($position === null) {
                return null;
            }

            $lines[] = mb_substr($text, 0, $position);
            $text = ltrim(mb_substr($text, $position + 1));
        }

        return $text === '' ? $lines : null;
    }

    private function lastBreak(string $text, string $breakAt): ?int
    {
        for ($position = mb_strlen($text) - 1; $position > 0; $position--) {
            if (str_contains($breakAt, mb_substr($text, $position, 1))) {
                return $position;
            }
        }

        return null;
    }

    /**
     * Only the last line is cut; the others still break at an item or a word, or in the word when it is longer than
     * the line.
     *
     * @param  non-empty-list<int>  $lengths
     * @return list<string>
     */
    private function cut(string $text, array $lengths): array
    {
        $lastLength = array_pop($lengths);

        $lines = [];
        foreach ($lengths as $length) {
            $position = $this->lastBreak(mb_substr($text, 0, $length + 1), ', ');
            $lines[] = mb_substr($text, 0, $position ?? $length);
            $text = ltrim(mb_substr($text, $position === null ? $length : $position + 1));
        }

        $lines[] = mb_strlen($text) <= $lastLength
            ? $text
            : mb_substr($text, 0, max(0, $lastLength - mb_strlen(self::CUT_MARK))).self::CUT_MARK;

        return $lines;
    }
}

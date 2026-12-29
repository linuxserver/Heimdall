<?php

declare(strict_types=1);

/*
 * This file is part of the league/commonmark package.
 *
 * (c) Colin O'Dell <colinodell@gmail.com>
 *
 * Original code based on the CommonMark JS reference parser (https://bitly.com/commonmark-js)
 *  - (c) John MacFarlane
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace League\CommonMark\Parser\Inline;

use League\CommonMark\Parser\Cursor;

/**
 * Finds where code spans end
 *
 * The backtick runs of a line are only looked for once, so that any number of searches in any order stays fast.
 *
 * @internal
 */
final class CodeSpanScanner
{
    /**
     * Max bound for backtick code span delimiters.
     *
     * @see https://github.com/commonmark/cmark/commit/8ed5c9d
     */
    private const MAX_BACKTICKS = 1000;

    /** @var \WeakReference<Cursor>|null */
    private ?\WeakReference $lastCursor = null;

    /** @var array<int, list<int>> Backtick count => ascending positions of the runs of exactly that length */
    private array $runs = [];

    /**
     * Moves the cursor from just after an opening backtick run to just after the run that closes it
     *
     * @param int $openTickLength Number of backticks in the opening run
     *
     * @return bool False if nothing closes it, in which case the cursor is not moved
     */
    public function advancePastCloser(int $openTickLength, Cursor $cursor): bool
    {
        if ($this->lastCursor === null || $this->lastCursor->get() !== $cursor) {
            $this->lastCursor = \WeakReference::create($cursor);
            $this->runs       = self::findRuns($cursor->getLine());
        }

        $runs     = $this->runs[$openTickLength] ?? [];
        $position = $cursor->getPosition();

        // Binary search for the first run at or after the cursor
        $low  = 0;
        $high = \count($runs);
        while ($low < $high) {
            $middle = \intdiv($low + $high, 2);
            if ($runs[$middle] < $position) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        if (! isset($runs[$low])) {
            return false;
        }

        $cursor->advanceBy($runs[$low] + $openTickLength - $position);

        return true;
    }

    /**
     * @return array<int, list<int>>
     */
    private static function findRuns(string $line): array
    {
        $isMultibyte  = ! \mb_check_encoding($line, 'ASCII');
        $runs         = [];
        $position     = 0;
        $previousByte = 0;
        $byte         = 0;
        while (($byte = \strpos($line, '`', $byte)) !== false) {
            $position += $isMultibyte ? \mb_strlen(\substr($line, $previousByte, $byte - $previousByte), 'UTF-8') : $byte - $previousByte;
            $length    = \strspn($line, '`', $byte);
            if ($length <= self::MAX_BACKTICKS) {
                $runs[$length][] = $position;
            }

            $previousByte = $byte;
            $byte        += $length;
        }

        return $runs;
    }
}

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

namespace League\CommonMark\Extension\CommonMark\Parser\Inline;

use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\Inline\CodeSpanScanner;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

final class BacktickParser implements InlineParserInterface
{
    /** @psalm-readonly */
    private CodeSpanScanner $scanner;

    public function __construct()
    {
        $this->scanner = new CodeSpanScanner();
    }

    public function getMatchDefinition(): InlineParserMatch
    {
        // Stop at the start of each run, and also just after a first backtick which might be escaped
        return InlineParserMatch::regex('(?<!`)`|(?<=\\\\`)`');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $cursor = $inlineContext->getCursor();
        if (! self::canOpenAt($cursor)) {
            return false;
        }

        $ticks = $cursor->matchInPlace('/\\G`+/');
        if ($ticks === null) {
            return false;
        }

        $currentPosition = $cursor->getPosition();

        if ($this->scanner->advancePastCloser(\strlen($ticks), $cursor)) {
            $code = $cursor->getSubstring($currentPosition, $cursor->getPosition() - $currentPosition - \strlen($ticks));

            $c = \str_replace("\n", ' ', $code);

            if (
                $c !== '' &&
                $c[0] === ' ' &&
                \substr($c, -1, 1) === ' ' &&
                \strspn($c, ' ') !== \strlen($c)
            ) {
                $c = \substr($c, 1, -1);
            }

            $inlineContext->getContainer()->appendChild(new Code($c));

            return true;
        }

        // If we got here, we didn't match a closing backtick sequence
        $inlineContext->getContainer()->appendChild(new Text($ticks));

        return true;
    }

    /**
     * Partway through a run, a code span can only open if the backtick before it was escaped
     */
    private static function canOpenAt(Cursor $cursor): bool
    {
        $line     = $cursor->getLine();
        $previous = $cursor->getBytePosition() - 1;
        if ($previous < 0 || $line[$previous] !== '`') {
            return true;
        }

        $firstBackslash = $previous;
        while ($firstBackslash > 0 && $line[$firstBackslash - 1] === '\\') {
            $firstBackslash--;
        }

        return ($previous - $firstBackslash) % 2 === 1;
    }
}

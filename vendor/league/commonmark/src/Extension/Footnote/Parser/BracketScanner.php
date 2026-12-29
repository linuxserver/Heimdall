<?php

declare(strict_types=1);

/*
 * This file is part of the league/commonmark package.
 *
 * (c) Colin O'Dell <colinodell@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace League\CommonMark\Extension\Footnote\Parser;

use League\CommonMark\Extension\CommonMark\Parser\Inline\AutolinkParser;
use League\CommonMark\Extension\CommonMark\Parser\Inline\HtmlInlineParser;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\Inline\CodeSpanScanner;
use League\CommonMark\Parser\InlineParserContext;
use League\CommonMark\Util\LinkParserHelper;

/**
 * Finds the brackets that could end a footnote, skipping any inside code spans, autolinks and HTML tags,
 * all of which bind more tightly than brackets
 *
 * @internal
 */
final class BracketScanner
{
    /**
     * How many times over a line may be read again before giving up on it
     *
     * Text is normally read once, as the main parser carries on from where a footnote ends or the next one starts. It
     * can disagree about what gets skipped here, though, such as when "<!--" is in an attribute list, and then every
     * footnote on the line could be followed by a search to its end.
     */
    private const MAX_REREADS = 4;

    /** @var \WeakReference<Cursor>|null */
    private ?\WeakReference $lastCursor = null;

    private int $readTo      = 0;
    private int $rereadsLeft = 0;

    /** @var array<int, int> Where the cursor ended up after each attempt to skip something, by starting position */
    private array $skips = [];

    /** @psalm-readonly */
    private CodeSpanScanner $codeSpans;

    /** @psalm-readonly */
    private HtmlInlineParser $htmlParser;

    public function __construct()
    {
        $this->codeSpans  = new CodeSpanScanner();
        $this->htmlParser = new HtmlInlineParser();
    }

    /**
     * Moves the cursor past the next bracket
     *
     * @return string|null "[", "]" or "^[", or null if there are none left or the line was read too many times
     */
    public function next(InlineParserContext $inlineContext): ?string
    {
        $cursor = $inlineContext->getCursor();
        if ($this->lastCursor === null || $this->lastCursor->get() !== $cursor) {
            $this->lastCursor  = \WeakReference::create($cursor);
            $this->readTo      = 0;
            $this->rereadsLeft = self::MAX_REREADS * \strlen($cursor->getLine());
            $this->skips       = [];
        }

        if ($this->rereadsLeft < 0) {
            return null;
        }

        $start = $cursor->getPosition();

        do {
            if ($cursor->getCurrentCharacter() === '<' && $this->skipAutolinkOrHtml($inlineContext)) {
                $token = '';
                continue;
            }

            $token = $cursor->matchInPlace('/\G(?:[^`<\\\\\[\]^]++|\\\\[`<\\\\]?+|`++|\^\[|[<\[\]^])/');
            if ($token !== null && $token[0] === '`') {
                $this->codeSpans->advancePastCloser(\strlen($token), $cursor);
            }
        } while ($token !== null && ! \in_array($token, ['[', ']', '^['], true));

        $this->countRereads($start, $cursor->getPosition());

        return $token;
    }

    /**
     * Moves the cursor past the destination and title of an inline link, if it's just after the link's text
     */
    public function skipLinkDestination(InlineParserContext $inlineContext): void
    {
        $cursor = $inlineContext->getCursor();
        if ($cursor->getCurrentCharacter() !== '(') {
            return;
        }

        $start = $cursor->getPosition();
        $this->trySkipping($cursor, static fn () => LinkParserHelper::parseInlineLink($cursor));
        $this->countRereads($start, $cursor->getPosition());
    }

    private function countRereads(int $from, int $to): void
    {
        $this->rereadsLeft -= \max(0, \min($to, $this->readTo) - $from);
        $this->readTo       = \max($to, $this->readTo);
    }

    private function skipAutolinkOrHtml(InlineParserContext $inlineContext): bool
    {
        $cursor = $inlineContext->getCursor();

        return $this->trySkipping($cursor, function () use ($cursor, $inlineContext): void {
            // Without (*NO_START_OPT), PCRE would first search the rest of the line for the required ">"
            if ($cursor->matchInPlace('/(*NO_START_OPT)\G(?:' . AutolinkParser::REGEX . ')/i') !== null) {
                return;
            }

            if (\preg_match('/[A-Za-z\/!?]/', $cursor->peek() ?? '') === 1) {
                $this->htmlParser->parse(new InlineParserContext($cursor, new Paragraph(), $inlineContext->getReferenceMap()));
            }
        });
    }

    /**
     * Makes each attempt only once, as one that fails may have read far ahead without moving the cursor
     *
     * @return bool Whether the cursor was moved
     */
    private function trySkipping(Cursor $cursor, \Closure $attempt): bool
    {
        $start = $cursor->getPosition();
        if (isset($this->skips[$start])) {
            $cursor->advanceBy($this->skips[$start] - $start);
        } else {
            $attempt();
            $this->skips[$start] = $cursor->getPosition();
        }

        return $cursor->getPosition() > $start;
    }
}

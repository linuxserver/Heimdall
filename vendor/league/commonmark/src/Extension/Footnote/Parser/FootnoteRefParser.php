<?php

/*
 * This file is part of the league/commonmark package.
 *
 * (c) Colin O'Dell <colinodell@gmail.com>
 * (c) Rezo Zero / Ambroise Maupate
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace League\CommonMark\Extension\Footnote\Parser;

use League\CommonMark\Extension\Footnote\Node\FootnoteRef;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;
use League\CommonMark\Reference\Reference;
use League\Config\ConfigurationAwareInterface;
use League\Config\ConfigurationInterface;

final class FootnoteRefParser implements InlineParserInterface, ConfigurationAwareInterface
{
    private ConfigurationInterface $config;

    /** @psalm-readonly */
    private BracketScanner $brackets;

    public function __construct()
    {
        $this->brackets = new BracketScanner();
    }

    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex('\[\^([^\s\]]++)(?:\]|(*SKIP)(*FAIL))');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        [$label] = $inlineContext->getSubMatches();
        $cursor  = $inlineContext->getCursor();
        if (\strpbrk($label, '`<') !== false && ! $this->isClosedByBracket($inlineContext)) {
            return false;
        }

        $cursor->advanceBy($inlineContext->getFullMatchLength());
        $inlineContext->getContainer()->appendChild(new FootnoteRef($this->createReference($label)));

        return true;
    }

    /**
     * The matched "]" doesn't end the reference if it's inside something like a code span
     */
    private function isClosedByBracket(InlineParserContext $inlineContext): bool
    {
        $cursor        = $inlineContext->getCursor();
        $previousState = $cursor->saveState();
        $end           = $cursor->getPosition() + $inlineContext->getFullMatchLength();
        $cursor->advanceBy(2);

        do {
            $bracket = $this->brackets->next($inlineContext);
        } while ($bracket !== null && $cursor->getPosition() < $end);

        $isClosed = $bracket !== null && $cursor->getPosition() === $end;
        $cursor->restoreState($previousState);

        return $isClosed;
    }

    private function createReference(string $label): Reference
    {
        return new Reference(
            $label,
            '#' . $this->config->get('footnote/footnote_id_prefix') . $label,
            $label
        );
    }

    public function setConfiguration(ConfigurationInterface $configuration): void
    {
        $this->config = $configuration;
    }
}

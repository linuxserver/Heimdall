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

use League\CommonMark\Environment\EnvironmentAwareInterface;
use League\CommonMark\Environment\EnvironmentInterface;
use League\CommonMark\Extension\Footnote\Node\FootnoteRef;
use League\CommonMark\Normalizer\TextNormalizerInterface;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;
use League\CommonMark\Reference\Reference;
use League\Config\ConfigurationInterface;

final class AnonymousFootnoteRefParser implements InlineParserInterface, EnvironmentAwareInterface
{
    private ConfigurationInterface $config;

    /** @psalm-readonly-allow-private-mutation */
    private TextNormalizerInterface $slugNormalizer;

    /** @psalm-readonly */
    private BracketScanner $brackets;

    public function __construct()
    {
        $this->brackets = new BracketScanner();
    }

    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex('\^\[(?!\])');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $cursor        = $inlineContext->getCursor();
        $previousState = $cursor->saveState();
        $cursor->advanceBy($inlineContext->getFullMatchLength());

        $start = $cursor->getPosition();
        $end   = $this->findEnd($inlineContext);
        $cursor->restoreState($previousState);

        if ($end === null) {
            return false;
        }

        $label = $cursor->getSubstring($start, $end - $start);
        $cursor->advanceBy($end + 1 - $cursor->getPosition());

        $reference = $this->createReference($label);
        $inlineContext->getContainer()->appendChild(new FootnoteRef($reference, $label));

        return true;
    }

    /**
     * Finds the position of the "]" which ends the note starting at the cursor
     *
     * The note may contain bracket pairs, such as links or citations; otherwise it ends at the first "]".
     * Looking for pairs stops at the next "^[", so that text isn't searched again for each unclosed note.
     */
    private function findEnd(InlineParserContext $inlineContext): ?int
    {
        $cursor      = $inlineContext->getCursor();
        $firstCloser = null;
        $isPairing   = true;
        $isInPair    = false;

        while ($isPairing || $firstCloser === null) {
            $bracket = $this->brackets->next($inlineContext);
            if ($bracket === null) {
                break;
            }

            if ($bracket === ']') {
                $closer = $cursor->getPosition() - 1;
                if ($isPairing && ! $isInPair) {
                    return $closer;
                }

                $firstCloser ??= $closer;
                $isInPair      = false;
                $this->brackets->skipLinkDestination($inlineContext);
            } elseif ($bracket === '^[' || $isInPair) {
                $isPairing = false;
            } else {
                $isInPair = true;
            }
        }

        return $firstCloser;
    }

    private function createReference(string $label): Reference
    {
        $refLabel = $this->slugNormalizer->normalize($label, ['length' => 20]);

        return new Reference(
            $refLabel,
            '#' . $this->config->get('footnote/footnote_id_prefix') . $refLabel,
            $label
        );
    }

    public function setEnvironment(EnvironmentInterface $environment): void
    {
        $this->config         = $environment->getConfiguration();
        $this->slugNormalizer = $environment->getSlugNormalizer();
    }
}

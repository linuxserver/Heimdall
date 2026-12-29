<?php

/*
 * This file is part of the league/commonmark package.
 *
 * (c) Colin O'Dell <colinodell@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace League\CommonMark\Extension\DescriptionList\Parser;

use League\CommonMark\Extension\DescriptionList\Node\Description;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;

final class DescriptionStartParser implements BlockStartParserInterface
{
    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if ($cursor->isIndented()) {
            return BlockStart::none();
        }

        $start = $cursor->getPosition();

        $cursor->advanceToNextNonSpaceOrTab();
        if ($cursor->matchInPlace('/\G:[ \t]+/') === null) {
            return BlockStart::none();
        }

        // Relative to the containing block, whose own markers or indentation come before $start
        $indentation = $cursor->getPosition() - $start;

        $terms = $parserState->getParagraphContent();

        $activeBlock = $parserState->getActiveBlockParser()->getBlock();

        if ($terms !== null && $terms !== '') {
            // New description; tight; term(s) sitting in pending block that we will replace
            $termParsers = self::splitTerms($terms);

            // The list starts where the paragraph did, each term is on its own line, and the description is on this line
            return BlockStart::of(...[new DescriptionListContinueParser()], ...$termParsers, ...[new DescriptionContinueParser(true, $indentation)])
                ->at($cursor)
                ->replaceActiveBlockParser()
                ->withLineOffsets(null, ...\range(\count($termParsers), 0));
        }

        if ($activeBlock instanceof Paragraph && $activeBlock->parent() instanceof Description) {
            // Additional description in the same list as the parent description
            return BlockStart::of(new DescriptionContinueParser(true, $indentation))->at($cursor);
        }

        if ($activeBlock->lastChild() instanceof Paragraph) {
            // New description; loose; term(s) sitting in previous closed paragraph block
            return BlockStart::of(new DescriptionContinueParser(false, $indentation))->at($cursor);
        }

        if ($parserState->getLastMatchedBlockParser()->getBlock()->lastChild() instanceof Description) {
            // Additional description after one that ends with another kind of block, such as a list
            return BlockStart::of(new DescriptionContinueParser(true, $indentation))->at($cursor);
        }

        // No preceding terms
        return BlockStart::none();
    }

    /**
     * @return array<int, DescriptionTermContinueParser>
     */
    private static function splitTerms(string $terms): array
    {
        $ret = [];
        foreach (\explode("\n", $terms) as $term) {
            $ret[] = new DescriptionTermContinueParser($term);
        }

        return $ret;
    }
}

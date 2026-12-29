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
use League\CommonMark\Extension\DescriptionList\Node\DescriptionList;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Parser\Block\AbstractBlockContinueParser;
use League\CommonMark\Parser\Block\BlockContinue;
use League\CommonMark\Parser\Block\BlockContinueParserInterface;
use League\CommonMark\Parser\Cursor;

final class DescriptionContinueParser extends AbstractBlockContinueParser
{
    private Description $block;

    private int $indentation;

    public function __construct(bool $tight, int $indentation)
    {
        $this->block       = new Description($tight);
        $this->indentation = $indentation;
    }

    public function getBlock(): Description
    {
        return $this->block;
    }

    public function tryContinue(Cursor $cursor, BlockContinueParserInterface $activeBlockParser): ?BlockContinue
    {
        if ($cursor->isBlank()) {
            if ($this->block->firstChild() === null) {
                // Blank line after empty item
                return BlockContinue::none();
            }

            $cursor->advanceToNextNonSpaceOrTab();

            return BlockContinue::at($cursor);
        }

        if ($cursor->getIndent() >= $this->indentation) {
            $cursor->advanceBy($this->indentation, true);

            return BlockContinue::at($cursor);
        }

        return BlockContinue::none();
    }

    public function closeBlock(): void
    {
        // Leave out trailing blank lines, as looseness checks compare the line numbers of neighboring blocks
        $lastChild = $this->block->lastChild();
        $this->block->setEndLine($lastChild instanceof AbstractBlock ? $lastChild->getEndLine() : $this->block->getStartLine());

        // A blank line before an additional description, or between two of its blocks, makes it loose, as in Markdown Extra
        $previous = $this->block->previous();
        if ($previous instanceof Description && $previous->getEndLine() !== $this->block->getStartLine() - 1) {
            $this->block->setTight(false);

            return;
        }

        $child = $this->block->firstChild();
        while ($child instanceof AbstractBlock) {
            $next = $child->next();
            if ($next instanceof AbstractBlock && $child->getEndLine() !== $next->getStartLine() - 1 && ! self::endUpInSameList($child, $next)) {
                $this->block->setTight(false);

                return;
            }

            $child = $next;
        }
    }

    private static function endUpInSameList(AbstractBlock $block, AbstractBlock $next): bool
    {
        return ($block instanceof Description || $block instanceof DescriptionList)
            && ($next instanceof Description || $next instanceof DescriptionList);
    }

    public function isContainer(): bool
    {
        return true;
    }

    public function canContain(AbstractBlock $childBlock): bool
    {
        return true;
    }
}

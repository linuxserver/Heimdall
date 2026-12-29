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

namespace League\CommonMark\Extension\CommonMark\Parser\Block;

use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListData;
use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Block\ParagraphParser;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;
use League\CommonMark\Util\RegexHelper;
use League\Config\ConfigurationAwareInterface;
use League\Config\ConfigurationInterface;

final class ListBlockStartParser implements BlockStartParserInterface, ConfigurationAwareInterface
{
    /** @psalm-readonly-allow-private-mutation */
    private ?ConfigurationInterface $config = null;

    /**
     * @var array<string, true>|null
     *
     * @psalm-readonly-allow-private-mutation
     */
    private ?array $bulletMarkers = null;

    public function setConfiguration(ConfigurationInterface $configuration): void
    {
        $this->config = $configuration;
    }

    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if ($cursor->isIndented()) {
            return BlockStart::none();
        }

        // Even a paragraph left empty by reference definitions limits which lists may interrupt it
        $listData = $this->parseList($cursor, $parserState->getLastMatchedBlockParser() instanceof ParagraphParser);
        if ($listData === null) {
            return BlockStart::none();
        }

        $listItemParser = new ListItemParser($listData);

        // prepend the list block if needed
        $matched = $parserState->getLastMatchedBlockParser();
        if (! ($matched instanceof ListBlockParser) || ! $listData->equals($matched->getBlock()->getListData())) {
            $listBlockParser = new ListBlockParser($listData);
            // We start out with assuming a list is tight. If we find a blank line, we set it to loose later.
            // TODO for 3.0: Just make them tight by default in the block so we can remove this call
            $listBlockParser->getBlock()->setTight(true);

            return BlockStart::of($listBlockParser, $listItemParser)->at($cursor);
        }

        return BlockStart::of($listItemParser)->at($cursor);
    }

    private function parseList(Cursor $cursor, bool $inParagraph): ?ListData
    {
        $indent = $cursor->getIndent();

        // Match in place to avoid copying the rest of the line at each nesting level.
        // Each skipped space or tab occupies one byte, regardless of its column width.
        $line     = $cursor->getLine();
        $position = $cursor->getNextNonSpacePosition();
        $offset   = $cursor->getBytePosition() + $position - $cursor->getPosition();

        $marker = $cursor->getNextNonSpaceCharacter();
        if ($marker !== null && isset(($this->bulletMarkers ?? $this->loadBulletMarkers())[$marker])) {
            $data               = new ListData();
            $data->markerOffset = $indent;
            $data->type         = ListBlock::TYPE_BULLET;
            $data->delimiter    = null;
            $data->bulletChar   = $marker;
            $markerLength       = 1;
            $markerBytes        = \strlen($marker);
        } elseif (\preg_match('/\G(\d{1,9})([.)])/', $line, $matches, 0, $offset) === 1 && (! $inParagraph || (int) $matches[1] === 1)) {
            $data               = new ListData();
            $data->markerOffset = $indent;
            $data->type         = ListBlock::TYPE_ORDERED;
            $data->start        = (int) $matches[1];
            $data->delimiter    = $matches[2] === '.' ? ListBlock::DELIM_PERIOD : ListBlock::DELIM_PAREN;
            $data->bulletChar   = null;
            $markerLength       = \strlen($matches[0]);
            $markerBytes        = $markerLength;
        } else {
            return null;
        }

        // Make sure we have spaces after
        $nextChar = $cursor->getCharacter($position + $markerLength);
        if (! ($nextChar === null || $nextChar === "\t" || $nextChar === ' ')) {
            return null;
        }

        // An empty list item cannot interrupt a paragraph.
        if ($inParagraph) {
            if (! \preg_match(RegexHelper::REGEX_NON_SPACE, $line, $matches, 0, $offset + $markerBytes)) {
                return null;
            }
        }

        $cursor->advanceToNextNonSpaceOrTab(); // to start of marker
        $cursor->advanceBy($markerLength, true); // to end of marker
        $data->padding = self::calculateListMarkerPadding($cursor, $markerLength);

        return $data;
    }

    private static function calculateListMarkerPadding(Cursor $cursor, int $markerLength): int
    {
        $start          = $cursor->saveState();
        $spacesStartCol = $cursor->getColumn();

        while ($cursor->getColumn() - $spacesStartCol < 5) {
            if (! $cursor->advanceBySpaceOrTab()) {
                break;
            }
        }

        $blankItem         = $cursor->isAtEnd();
        $spacesAfterMarker = $cursor->getColumn() - $spacesStartCol;

        if ($spacesAfterMarker >= 5 || $spacesAfterMarker < 1 || $blankItem) {
            $cursor->restoreState($start);
            $cursor->advanceBySpaceOrTab();

            return $markerLength + 1;
        }

        return $markerLength + $spacesAfterMarker;
    }

    /**
     * @return array<string, true>
     */
    private function loadBulletMarkers(): array
    {
        // No configuration given - use the defaults
        if ($this->config === null) {
            return $this->bulletMarkers = ['*' => true, '+' => true, '-' => true];
        }

        $markers = $this->config->get('commonmark/unordered_list_markers');
        \assert(\is_array($markers));

        // Each configured string contributes every (UTF-8) character it contains
        $this->bulletMarkers = [];
        foreach ($markers as $marker) {
            $chars = \preg_split('//u', (string) $marker, -1, \PREG_SPLIT_NO_EMPTY);
            foreach ($chars === false ? \str_split((string) $marker) : $chars as $char) {
                $this->bulletMarkers[(string) $char] = true;
            }
        }

        return $this->bulletMarkers;
    }
}

<?php

declare(strict_types=1);

/*
 * This is part of the league/commonmark package.
 *
 * (c) Martin Hasoň <martin.hason@gmail.com>
 * (c) Webuni s.r.o. <info@webuni.cz>
 * (c) Colin O'Dell <colinodell@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace League\CommonMark\Extension\Table;

use League\CommonMark\Node\Node;
use League\CommonMark\Parser\Block\AbstractBlockContinueParser;
use League\CommonMark\Parser\Block\BlockContinue;
use League\CommonMark\Parser\Block\BlockContinueParserInterface;
use League\CommonMark\Parser\Block\BlockContinueParserWithInlinesInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\InlineParserEngineInterface;
use League\CommonMark\Util\ArrayCollection;

final class TableParser extends AbstractBlockContinueParser implements BlockContinueParserWithInlinesInterface
{
    /**
     * @internal
     */
    public const DEFAULT_MAX_AUTOCOMPLETED_CELLS = 10_000;

    /** @psalm-readonly */
    private Table $block;

    /**
     * @var ArrayCollection<string>
     *
     * @psalm-readonly-allow-private-mutation
     */
    private ArrayCollection $bodyLines;

    /**
     * @var array<int, string|null>
     * @psalm-var array<int, TableCell::ALIGN_*|null>
     * @phpstan-var array<int, TableCell::ALIGN_*|null>
     *
     * @psalm-readonly
     */
    private array $columns;

    /**
     * @var array<int, string>
     *
     * @psalm-readonly-allow-private-mutation
     */
    private array $headerCells;

    /** @psalm-readonly-allow-private-mutation */
    private bool $nextIsSeparatorLine = true;

    /** @psalm-readonly */
    private int $maxAutocompletedCells;

    /**
     * Whether the current line may be added to the table as a lazy continuation line
     *
     * @psalm-readonly-allow-private-mutation
     */
    private bool $canHaveLazyContinuationLines = false;

    /**
     * @param array<int, string|null> $columns
     * @param array<int, string>      $headerCells
     *
     * @psalm-param array<int, TableCell::ALIGN_*|null> $columns
     *
     * @phpstan-param array<int, TableCell::ALIGN_*|null> $columns
     */
    public function __construct(array $columns, array $headerCells, int $remainingAutocompletedCells = self::DEFAULT_MAX_AUTOCOMPLETED_CELLS)
    {
        $this->block                 = new Table();
        $this->bodyLines             = new ArrayCollection();
        $this->columns               = $columns;
        $this->headerCells           = $headerCells;
        $this->maxAutocompletedCells = $remainingAutocompletedCells;
    }

    public function canHaveLazyContinuationLines(): bool
    {
        return $this->canHaveLazyContinuationLines;
    }

    public function getBlock(): Table
    {
        return $this->block;
    }

    public function tryContinue(Cursor $cursor, BlockContinueParserInterface $activeBlockParser): ?BlockContinue
    {
        // Every row is added as a lazy continuation line, like a paragraph line. This lets any line that starts
        // another block (a block quote, list, heading, fence, ...) end the table, even if it contains a pipe.
        // This is only reached when all enclosing containers matched; lines whose containers didn't match must
        // not be added lazily.
        // A line with only a pipe (and spaces or tabs) has no cells, so it is not a row; it ends the table, as in GFM.
        $this->canHaveLazyContinuationLines = \trim($cursor->getRemainder(), " \t") !== '|';

        return BlockContinue::none();
    }

    public function addLine(string $line): void
    {
        $this->canHaveLazyContinuationLines = false;

        if ($this->nextIsSeparatorLine) {
            $this->nextIsSeparatorLine = false;
        } else {
            $this->bodyLines[] = $line;
        }
    }

    public function parseInlines(InlineParserEngineInterface $inlineParser): void
    {
        $headerColumns = \count($this->headerCells);

        $head = new TableSection(TableSection::TYPE_HEAD);
        $this->block->appendChild($head);

        $headerRow = new TableRow();
        $head->appendChild($headerRow);
        for ($i = 0; $i < $headerColumns; $i++) {
            $cell      = $this->headerCells[$i];
            $tableCell = $this->parseCell($cell, $i, $inlineParser);
            $tableCell->setType(TableCell::TYPE_HEADER);
            $headerRow->appendChild($tableCell);
        }

        // The limit applies to the whole document; otherwise many small tables could each use all of it
        $root               = $this->getRootNode();
        $autocompletedCells = (int) $root->data->get('table_extension/autocompleted_cells', 0);

        $body = null;
        foreach ($this->bodyLines as $rowLine) {
            $cells = self::split($rowLine);
            $row   = new TableRow();

            // Body can not have more columns than head
            for ($i = 0; $i < $headerColumns; $i++) {
                // It can have less columns though, in which case we'll autocomplete the empty ones (up to some limit)
                if (! isset($cells[$i]) && ++$autocompletedCells > $this->maxAutocompletedCells) {
                    // Too many cells were auto-completed, so leave this row short rather than dropping its content
                    break;
                }

                $cell      = $cells[$i] ?? '';
                $tableCell = $this->parseCell($cell, $i, $inlineParser);
                $row->appendChild($tableCell);
            }

            if ($body === null) {
                // It's valid to have a table without body. In that case, don't add an empty TableBody node.
                $body = new TableSection();
                $this->block->appendChild($body);
            }

            $body->appendChild($row);
        }

        $root->data->set('table_extension/autocompleted_cells', \min($autocompletedCells, $this->maxAutocompletedCells));
    }

    private function getRootNode(): Node
    {
        $node = $this->block;
        while (($parent = $node->parent()) !== null) {
            $node = $parent;
        }

        return $node;
    }

    private function parseCell(string $cell, int $column, InlineParserEngineInterface $inlineParser): TableCell
    {
        $tableCell = new TableCell(TableCell::TYPE_DATA, $this->columns[$column] ?? null);

        if ($cell !== '') {
            $inlineParser->parse(\trim($cell), $tableCell);
        }

        return $tableCell;
    }

    /**
     * @internal
     *
     * @return array<int, string>
     */
    public static function split(string $line): array
    {
        $line  = \trim($line);
        $start = ($line[0] ?? '') === '|' ? 1 : 0;
        $cells = [];
        $cell  = '';

        while (($pipe = \strpos($line, '|', $start)) !== false) {
            // Even after multiple backslashes, only the one immediately before the pipe is consumed.
            if ($pipe > $start && $line[$pipe - 1] === '\\') {
                $cell .= \substr($line, $start, $pipe - $start - 1);
                $cell .= '|';
            } else {
                $cells[] = $cell . \substr($line, $start, $pipe - $start);
                $cell    = '';
            }

            $start = $pipe + 1;
        }

        if ($cell !== '' || $start < \strlen($line)) {
            $cells[] = $cell . \substr($line, $start);
        }

        return $cells;
    }
}

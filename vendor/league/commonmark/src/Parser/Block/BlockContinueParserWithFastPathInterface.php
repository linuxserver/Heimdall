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

namespace League\CommonMark\Parser\Block;

/**
 * Optional interface for block parsers that can often continue with a line without needing a Cursor
 *
 * Building a Cursor for every line is a noticeable cost for blocks that hold many plain lines, such as code blocks.
 * Implementing this interface lets the MarkdownParser offer such lines to the block parser first.
 */
interface BlockContinueParserWithFastPathInterface extends BlockContinueParserInterface
{
    /**
     * Try to continue the block with the given line, adding it to the block if successful
     *
     * The MarkdownParser only calls this when this parser's block is the only open block besides the document
     * (a top-level block with no open children), so there are no container prefixes for other parsers to consume.
     * Lines inside block quotes, list items or any other container always take the normal path.
     *
     * The line is the complete input line, without its line ending, after NUL characters have been replaced.
     * The MarkdownParser has already checked that it is valid UTF-8, so implementations don't need to.
     *
     * Return true only after adding the line to the block. Accepting a line must have exactly the same effect as
     * the normal path would: tryContinue() returning a BlockContinue that is not finalizing, followed by
     * addLine() with the remainder of the Cursor at that BlockContinue's state.
     *
     * This is meant for leaf blocks: ones that aren't containers, aren't paragraph-like and have no lazy continuation
     * lines. Accepting a line also skips the block start parsers, so container and paragraph-like parsers must not
     * implement this interface.
     *
     * Return false, without changing any state, whenever that isn't certain (for example, when the line might
     * close the block or needs column-aware handling of tabs). The line then takes the normal path through
     * tryContinue() and the block start parsers.
     *
     * @param string $line The full line, without its line ending
     *
     * @return bool Whether the line was added to the block
     */
    public function tryContinueWithoutCursor(string $line): bool;
}

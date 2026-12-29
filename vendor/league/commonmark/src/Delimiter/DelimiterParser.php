<?php

declare(strict_types=1);

namespace League\CommonMark\Delimiter;

use League\CommonMark\Delimiter\Processor\DelimiterProcessorCollection;
use League\CommonMark\Delimiter\Processor\DelimiterProcessorInterface;
use League\CommonMark\Delimiter\Processor\StaggeredDelimiterProcessor;
use League\CommonMark\Delimiter\Processor\TransparentDelimiterProcessorInterface;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;
use League\CommonMark\Util\RegexHelper;

/**
 * Delimiter parsing is implemented as an Inline Parser with the lowest-possible priority
 *
 * @internal
 */
final class DelimiterParser implements InlineParserInterface
{
    private DelimiterProcessorCollection $collection;

    public function __construct(DelimiterProcessorCollection $collection)
    {
        $this->collection = $collection;
    }

    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::oneOf(...$this->collection->getDelimiterCharacters());
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $character = $inlineContext->getFullMatch();
        $numDelims = 0;
        $cursor    = $inlineContext->getCursor();
        $processor = $this->collection->getDelimiterProcessor($character);

        \assert($processor !== null); // Delimiter processor should never be null here

        $charBefore = $cursor->peek(-1) ?? "\n";

        while ($cursor->peek($numDelims) === $character) {
            ++$numDelims;
        }

        if ($numDelims < $processor->getMinLength()) {
            return false;
        }

        $cursor->advanceBy($numDelims);

        $charAfter = $cursor->getCurrentCharacter() ?? "\n";

        [$canOpen, $canClose] = self::determineCanOpenOrClose($charBefore, $charAfter, $character, $processor);

        // Delimiters can also open or close as if the transparent ones next to them weren't there
        $charBeforeTransparent = $this->getCharPastTransparentRuns($cursor, -$numDelims - 1, -1, $character);
        $charAfterTransparent  = $this->getCharPastTransparentRuns($cursor, 0, 1, $character);
        if ($charBeforeTransparent !== $charBefore || $charAfterTransparent !== $charAfter) {
            [$canOpenAround, $canCloseAround] = self::determineCanOpenOrClose($charBeforeTransparent, $charAfterTransparent, $character, $processor);

            $canOpen  = $canOpen || $canOpenAround;
            $canClose = $canClose || $canCloseAround;
        }

        if (! ($canOpen || $canClose)) {
            $inlineContext->getContainer()->appendChild(new Text(\str_repeat($character, $numDelims)));

            return true;
        }

        $node = new Text(\str_repeat($character, $numDelims), [
            'delim' => true,
        ]);
        $inlineContext->getContainer()->appendChild($node);

        // Add entry to stack to this opener
        $delimiter = new Delimiter($character, $numDelims, $node, $canOpen, $canClose, $inlineContext->getCursor()->getPosition());
        $inlineContext->getDelimiterStack()->push($delimiter);

        return true;
    }

    /**
     * Returns the first character, starting at the given offset, that isn't part of a transparent delimiter run
     *
     * This also stops at $character itself, so that no text is scanned more than once per delimiter character.
     */
    private function getCharPastTransparentRuns(Cursor $cursor, int $offset, int $direction, string $character): string
    {
        while (($char = $cursor->peek($offset)) !== null && $char !== $character) {
            $processor = $this->collection->getDelimiterProcessor($char);
            if ($processor === null) {
                break;
            }

            $length = 0;
            while ($cursor->peek($offset) === $char) {
                $offset += $direction;
                ++$length;
            }

            if (! self::isTransparent($processor, $length)) {
                break;
            }
        }

        return $char ?? "\n";
    }

    private static function isTransparent(DelimiterProcessorInterface $processor, int $length): bool
    {
        // One character can have several processors, and the run's length decides which of them is used
        if ($processor instanceof StaggeredDelimiterProcessor) {
            $processor = $processor->getProcessorForLength($length);
        }

        return $processor instanceof TransparentDelimiterProcessorInterface && $length >= $processor->getMinLength();
    }

    /**
     * @return bool[]
     */
    private static function determineCanOpenOrClose(string $charBefore, string $charAfter, string $character, DelimiterProcessorInterface $delimiterProcessor): array
    {
        $afterIsWhitespace   = \preg_match(RegexHelper::REGEX_UNICODE_WHITESPACE_CHAR, $charAfter);
        $afterIsPunctuation  = \preg_match(RegexHelper::REGEX_PUNCTUATION, $charAfter);
        $beforeIsWhitespace  = \preg_match(RegexHelper::REGEX_UNICODE_WHITESPACE_CHAR, $charBefore);
        $beforeIsPunctuation = \preg_match(RegexHelper::REGEX_PUNCTUATION, $charBefore);

        $leftFlanking  = ! $afterIsWhitespace && (! $afterIsPunctuation || $beforeIsWhitespace || $beforeIsPunctuation);
        $rightFlanking = ! $beforeIsWhitespace && (! $beforeIsPunctuation || $afterIsWhitespace || $afterIsPunctuation);

        if ($character === '_') {
            $canOpen  = $leftFlanking && (! $rightFlanking || $beforeIsPunctuation);
            $canClose = $rightFlanking && (! $leftFlanking || $afterIsPunctuation);
        } else {
            $canOpen  = $leftFlanking && $character === $delimiterProcessor->getOpeningCharacter();
            $canClose = $rightFlanking && $character === $delimiterProcessor->getClosingCharacter();
        }

        return [$canOpen, $canClose];
    }
}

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

namespace League\CommonMark\Extension\Autolink;

use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

final class EmailAutolinkParser implements InlineParserInterface
{
    // A local part can only start where a run of local-part characters starts, or where the previous
    // match ended (\G), so each run is scanned once rather than once per character. As in cmark-gfm, a dot
    // is only part of the domain when an alphanumeric follows it.
    //
    // Each domain label costs a step of PCRE's match limit, so a match covers at most 64 labels; any more
    // are matched separately, starting at \G right after a label character, and parse() joins them up.
    // Otherwise a long enough domain would make the regex fail for the whole paragraph.
    //
    // A candidate that parse() will reject is still matched, so that the next one starts where it ended
    // rather than inside it. The exception is one followed by another @: as in cmark-gfm, its domain is
    // then the next candidate's local part, so the match fails and is retried from the domain.
    private const REGEX = '(?:\G(?<=[A-Za-z0-9\-_])(?:\.[A-Za-z0-9][A-Za-z0-9\-_]*+){1,64}+|(?:(?<![A-Za-z0-9])(?:mailto|xmpp):|\G|(?<![A-Za-z0-9.\-_+]))[A-Za-z0-9.\-_+]++@[A-Za-z0-9\-_]*+(?:(?:\.[A-Za-z0-9][A-Za-z0-9\-_]*+){1,64}+(?:(?<=[A-Za-z])|(?!@))|(?!@|\.[A-Za-z0-9])))';

    private const ALPHANUMERIC = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    private const LABEL_CHARACTERS = self::ALPHANUMERIC . '-_';

    // The GFM spec doesn't list - and _, but cmark-gfm accepts them
    private const RESOURCE_CHARACTERS = self::ALPHANUMERIC . '@.-_';

    public function getMatchDefinition(): InlineParserMatch
    {
        // Case-sensitive so that [A-Za-z] can't match non-ASCII letters such as the Kelvin sign, which
        // would make the byte length used by parse() differ from the character length
        return InlineParserMatch::regex(self::REGEX)->caseSensitive();
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $match = $inlineContext->getFullMatch();
        // A match without an @ only continues the domain of an earlier match
        $atPosition = \strpos($match, '@');
        if ($atPosition === false) {
            return false;
        }

        // Match cmark-gfm: the domain must contain a dot
        if (\strpos($match, '.', $atPosition) === false) {
            return false;
        }

        $cursor = $inlineContext->getCursor();
        $line   = $cursor->getLine();
        $start  = $cursor->getBytePosition();
        $end    = $start + \strlen($match);
        while (($line[$end] ?? '') === '.' && \strspn($line, self::ALPHANUMERIC, $end + 1, 1) === 1) {
            $end += 2 + \strspn($line, self::LABEL_CHARACTERS, $end + 2);
        }

        $email = \substr($line, $start, $end - $start);

        // GFM extended protocol autolinks: only xmpp: may be followed by a /resource
        $resource = '';
        if (\strpos($email, 'xmpp:') === 0 && ($line[$end] ?? '') === '/') {
            $resource = \rtrim(\substr($line, $end + 1, \strspn($line, self::RESOURCE_CHARACTERS, $end + 1)), '.-_');
        }

        // As in cmark-gfm, an address without a resource must end with an ASCII letter
        $lastChar       = \substr($email, -1);
        $endsWithLetter = ($lastChar >= 'a' && $lastChar <= 'z') || ($lastChar >= 'A' && $lastChar <= 'Z');
        if ($resource !== '') {
            $email .= '/' . $resource;
        } elseif (! $endsWithLetter) {
            return false;
        }

        // Only a protocol autolink can contain a colon; otherwise it's a bare address
        $url = \strpos($email, ':') === false ? 'mailto:' . $email : $email;

        $cursor->advanceBy(\strlen($email));
        $inlineContext->getContainer()->appendChild(new Link($url, $email));

        return true;
    }
}

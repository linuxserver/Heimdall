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
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

final class UrlAutolinkParser implements InlineParserInterface
{
    private const ALLOWED_AFTER = [null, ' ', "\t", "\n", "\x0b", "\x0c", "\x0d", '*', '_', '~', '('];

    private const TRAILING_PUNCTUATION = ['?' => true, '!' => true, '.' => true, ',' => true, ':' => true, '*' => true, '_' => true, '~' => true, "'" => true, '"' => true];

    // RegEx adapted from https://github.com/symfony/symfony/blob/6.3/src/Symfony/Component/Validator/Constraints/UrlValidator.php
    private const REGEX = '~
        (
            # Must start with a supported scheme + auth, or "www"
            (?:
                (?:%s)://                                                                                  # protocol
                (?:(?:(?:[\_\.\pL\pN-]++|%%[0-9A-Fa-f]{2})++:)?(?:[\_\.\pL\pN-]++|%%[0-9A-Fa-f]{2})++@)?   # basic auth
            |www\.)
            (?:
                (?:
                    (?:xn--[a-z0-9-]++\.)*+xn--[a-z0-9-]++            # a domain name using punycode
                        |
                    (?:[\pL\pN\pS\pM\-\_]++\.){1,127}[\pL\pN\pM]++(?:-++[\pL\pN\pM]++)*+ # a multi-level domain name; total length must be 253 bytes or less
                        |
                    [\pL\pN\pM\-\_]++                                 # a single-level domain name
                )\.?
                    |                                                 # or
                \d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}                    # an IP address
                    |                                                 # or
                \[
                    (?:(?:(?:(?:(?:(?:(?:[0-9a-f]{1,4})):){6})(?:(?:(?:(?:(?:[0-9a-f]{1,4})):(?:(?:[0-9a-f]{1,4})))|(?:(?:(?:(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9]))\.){3}(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9])))))))|(?:(?:::(?:(?:(?:[0-9a-f]{1,4})):){5})(?:(?:(?:(?:(?:[0-9a-f]{1,4})):(?:(?:[0-9a-f]{1,4})))|(?:(?:(?:(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9]))\.){3}(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9])))))))|(?:(?:(?:(?:(?:[0-9a-f]{1,4})))?::(?:(?:(?:[0-9a-f]{1,4})):){4})(?:(?:(?:(?:(?:[0-9a-f]{1,4})):(?:(?:[0-9a-f]{1,4})))|(?:(?:(?:(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9]))\.){3}(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9])))))))|(?:(?:(?:(?:(?:(?:[0-9a-f]{1,4})):){0,1}(?:(?:[0-9a-f]{1,4})))?::(?:(?:(?:[0-9a-f]{1,4})):){3})(?:(?:(?:(?:(?:[0-9a-f]{1,4})):(?:(?:[0-9a-f]{1,4})))|(?:(?:(?:(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9]))\.){3}(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9])))))))|(?:(?:(?:(?:(?:(?:[0-9a-f]{1,4})):){0,2}(?:(?:[0-9a-f]{1,4})))?::(?:(?:(?:[0-9a-f]{1,4})):){2})(?:(?:(?:(?:(?:[0-9a-f]{1,4})):(?:(?:[0-9a-f]{1,4})))|(?:(?:(?:(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9]))\.){3}(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9])))))))|(?:(?:(?:(?:(?:(?:[0-9a-f]{1,4})):){0,3}(?:(?:[0-9a-f]{1,4})))?::(?:(?:[0-9a-f]{1,4})):)(?:(?:(?:(?:(?:[0-9a-f]{1,4})):(?:(?:[0-9a-f]{1,4})))|(?:(?:(?:(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9]))\.){3}(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9])))))))|(?:(?:(?:(?:(?:(?:[0-9a-f]{1,4})):){0,4}(?:(?:[0-9a-f]{1,4})))?::)(?:(?:(?:(?:(?:[0-9a-f]{1,4})):(?:(?:[0-9a-f]{1,4})))|(?:(?:(?:(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9]))\.){3}(?:(?:25[0-5]|(?:[1-9]|1[0-9]|2[0-4])?[0-9])))))))|(?:(?:(?:(?:(?:(?:[0-9a-f]{1,4})):){0,5}(?:(?:[0-9a-f]{1,4})))?::)(?:(?:[0-9a-f]{1,4})))|(?:(?:(?:(?:(?:(?:[0-9a-f]{1,4})):){0,6}(?:(?:[0-9a-f]{1,4})))?::))))
                \]  # an IPv6 address
            )
            (?::([0-9]++))?                                                       # a port (optional)
        )~ixuA';

    // Matched separately after the host is validated, so a rejected host never costs a scan of a long path
    private const PATH     = '(?:/ (?:[\pL\pN\-._\~!$&\'()*+,;=:@/]++|%[0-9A-Fa-f]{2})*+ )?+';
    private const QUERY    = '(?:\? (?:[\pL\pN\-._\~!$&\'\[\]()*+,;=:@/?]++|%[0-9A-Fa-f]{2})*+ )?+';
    private const FRAGMENT = '(?:\# (?:[\pL\pN\-._\~!$&\'()*+,;=:@/?]++|%[0-9A-Fa-f]{2})*+ )?+';

    // Used when a bracket is open. Stops at each "]", since scanning the whole query and then trimming it is quadratic
    // for inputs like "[ [ [ ](http://a.b/?c](http://a.b/?c](http://a.b/?c"
    private const QUERY_PART = '(?:[\pL\pN\-._\~!$&\'\[()*+,;=:@/?]++|%[0-9A-Fa-f]{2})*+ (?=(?<closingBracket>\])?)';

    private const PATH_QUERY_FRAGMENT_REGEX = '~' . self::PATH . self::QUERY . self::FRAGMENT . '~ixuA';
    private const LINK_TEXT_REGEX           = '~' . self::PATH . '(?:\? ' . self::QUERY_PART . ')?+' . self::FRAGMENT . '~ixuA';
    private const QUERY_CONTINUATION_REGEX  = '~\]' . self::QUERY_PART . self::FRAGMENT . '~ixuA';

    /**
     * @var string[]
     *
     * @psalm-readonly
     */
    private array $prefixes = ['www.'];

    /**
     * @psalm-var non-empty-string
     *
     * @psalm-readonly
     */
    private string $finalRegex;

    private string $defaultProtocol;

    /**
     * The cursor whose paragraph made PCRE give up (backtrack/recursion limit); later prefixes in that
     * paragraph are not autolinked, since each would hit the same limit after another long scan
     *
     * @var \WeakReference<Cursor>|null
     */
    private ?\WeakReference $failedCursor = null;

    /**
     * @param array<int, string> $allowedProtocols
     */
    public function __construct(array $allowedProtocols = ['http', 'https', 'ftp'], string $defaultProtocol = 'http')
    {
        $quotedProtocols = \array_map(static fn (string $protocol): string => \preg_quote($protocol, '~'), $allowedProtocols);

        /**
         * @psalm-suppress PropertyTypeCoercion
         */
        $this->finalRegex = \sprintf(self::REGEX, \implode('|', $quotedProtocols));

        foreach ($allowedProtocols as $protocol) {
            $this->prefixes[] = $protocol . '://';
        }

        $this->defaultProtocol = $defaultProtocol;
    }

    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::oneOf(...$this->prefixes);
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $cursor = $inlineContext->getCursor();

        // Autolinks can only come at the beginning of a line, after whitespace, or certain delimiting characters
        $previousChar = $cursor->peek(-1);
        if (! \in_array($previousChar, self::ALLOWED_AFTER, true)) {
            return false;
        }

        if ($this->failedCursor !== null && $this->failedCursor->get() === $cursor) {
            return false;
        }

        $line     = $cursor->getLine();
        $position = $cursor->getBytePosition();

        // The prefixes are matched case-insensitively so schemes like "HTTP://" work, but GFM only recognizes a lowercase "www."
        $isWww = \substr_compare($line, 'www.', $position, 4, true) === 0;
        if ($isWww && \substr_compare($line, 'www.', $position, 4) !== 0) {
            return false;
        }

        // Like cmark-gfm, check the domain (stopping at any userinfo's "@") before the costlier regex
        $hostStart = $isWww ? $position : (int) \strpos($line, '://', $position) + 3;
        if ($hostStart >= \strlen($line)) {
            return false;
        }

        // IPv6 literals are fully validated by the regex, but other hosts must pass GFM's domain checks
        $isValidDomain = true;
        if ($line[$hostStart] !== '[') {
            if (! $isWww && ! self::isHostChar($line, $hostStart)) {
                return false;
            }

            $isValidDomain = self::checkDomain($line, $hostStart);
            if ($isValidDomain === false) {
                return false;
            }
        }

        // The regex is anchored (the "A" modifier) and matched against the full line at the current byte offset
        // rather than against a fresh copy of the remaining text. This avoids re-allocating and re-validating (the
        // "u" modifier) the entire remainder on every prefix occurrence, which would otherwise be quadratic.
        $result = \preg_match($this->finalRegex, $line, $matches, 0, $position);
        if ($result === false) {
            $this->failedCursor = \WeakReference::create($cursor);
        }

        if ($result !== 1) {
            return false;
        }

        $matchEnd = $position + \strlen($matches[0]);
        $url      = $matches[0];
        $depth    = 0;
        $regex    = $inlineContext->getDelimiterStack()->getLastBracket() === null ? self::PATH_QUERY_FRAGMENT_REGEX : self::LINK_TEXT_REGEX;

        while (true) {
            $result = \preg_match($regex, $line, $rest, 0, $position + \strlen($url));
            if ($result === false) {
                $this->failedCursor = \WeakReference::create($cursor);
            }

            if ($result !== 1) {
                return false;
            }

            $url .= $rest[0];
            if (! isset($rest['closingBracket'])) {
                break;
            }

            // Keep paired brackets like filter[name] but leave the first unmatched "]" for the link parser.
            $depth += \substr_count($rest[0], '[');
            if ($depth === 0) {
                break;
            }

            $depth--;
            $regex = self::QUERY_CONTINUATION_REGEX;
        }

        // Don't link a host that the regex only partially matched (as in "http://a.b-/c"), unless it's too long to check
        // or a port follows it (like in 2.10, "http://a.b:80x" links "http://a.b:80")
        if ($isValidDomain === true && $url === $matches[0] && ($matches[2] ?? '') === '' && self::continuesHost($line, $matchEnd)) {
            return false;
        }

        $url = self::trimTrailingDelimiters($url);

        // Trimming can consume the entire host (as in "www.___"), leaving only the prefix; other hosts start with a
        // character that isn't trimmed
        if ($isWww && \strlen($url) <= 4) {
            return false;
        }

        $cursor->advanceBy(\mb_strlen($url, 'UTF-8'));

        // Auto-prefix 'http(s)://' onto 'www' URLs
        if ($isWww) {
            $inlineContext->getContainer()->appendChild(new Link($this->defaultProtocol . '://' . $url, $url));

            return true;
        }

        $inlineContext->getContainer()->appendChild(new Link($url, $url));

        return true;
    }

    /**
     * Mirrors cmark-gfm's autolink_delim(): trailing punctuation, unbalanced closing parens and a trailing
     * entity-like "&name;" are peeled off the end one at a time, in whatever order they appear. Unlike cmark-gfm,
     * entity names may contain digits (like "&frac12;"), as the GFM spec says.
     *
     * @psalm-pure
     */
    private static function trimTrailingDelimiters(string $url): string
    {
        $end     = \strlen($url);
        $opening = \substr_count($url, '(');
        $closing = \substr_count($url, ')');

        while ($end > 0) {
            $c = $url[$end - 1];

            if ($c === ')') {
                if ($closing <= $opening) {
                    break;
                }

                $closing--;
                $end--;
            } elseif (isset(self::TRAILING_PUNCTUATION[$c])) {
                $end--;
            } elseif ($c === ';') {
                $start = $end - 2;
                while ($start > 0 && self::isAsciiAlnum($url[$start])) {
                    $start--;
                }

                if ($start >= 0 && $start < $end - 2 && $url[$start] === '&') {
                    $end = $start;
                } else {
                    $end--;
                }
            } else {
                break;
            }
        }

        return \substr($url, 0, $end);
    }

    /**
     * Mirrors cmark-gfm's check_domain(): hosts with an underscore in either of their last two labels aren't linked.
     * Like cmark-gfm, hosts with more than 10 dots aren't checked (null is returned), which keeps scans from
     * overlapping "www." prefixes linear. Unlike cmark-gfm, underscores and dots at the very end of the host are
     * ignored unless a port, path, query, fragment or userinfo follows, since they're trimmed anyway and are likely
     * emphasis (as in "_www.example.com_."). Also unlike cmark-gfm, which checks byte by byte and so stops partway
     * through a multi-byte character, whole characters are checked, so "http://é_a.b" isn't linked.
     *
     * @psalm-pure
     */
    private static function checkDomain(string $line, int $hostStart): ?bool
    {
        $length = \strlen($line);
        $dots   = 0;

        for ($end = $hostStart + \max(1, self::hostCharLength($line, $hostStart)); $end < $length; $end++) {
            if ($line[$end] === '\\' && $end + 1 < $length) {
                $end++;
            }

            $c = $line[$end];
            if ($c === '.') {
                if (++$dots > 10) {
                    return null;
                }
            } elseif ($c !== '_' && $c !== '-') {
                $charLength = self::hostCharLength($line, $end);
                if ($charLength === 0) {
                    break;
                }

                $end += $charLength - 1;
            }
        }

        if (! self::continuesUrl($line, $end)) {
            while ($end > $hostStart + 1 && ($line[$end - 1] === '_' || $line[$end - 1] === '.')) {
                $end--;
            }
        }

        $underscores         = 0;
        $previousUnderscores = 0;
        for ($i = $hostStart + 1; $i < $end; $i++) {
            if ($line[$i] === '_') {
                $underscores++;
            } elseif ($line[$i] === '.') {
                $previousUnderscores = $underscores;
                $underscores         = 0;
            }
        }

        return $previousUnderscores === 0 && $underscores === 0;
    }

    /**
     * Whether a port, path, query, fragment or userinfo starts at $offset
     *
     * @psalm-pure
     */
    private static function continuesUrl(string $line, int $offset): bool
    {
        $c = $line[$offset] ?? '';
        if ($c === ':') {
            return self::isAsciiAlnum($line[$offset + 1] ?? '');
        }

        return $c === '/' || $c === '?' || $c === '#' || $c === '@';
    }

    /**
     * Whether $offset is followed by more of a host name, or by hyphens or underscores and then more of the URL
     *
     * @psalm-pure
     */
    private static function continuesHost(string $line, int $offset): bool
    {
        $skipped = \strspn($line, '-_', $offset);
        $offset += $skipped;
        if ($offset >= \strlen($line)) {
            return false;
        }

        if ($skipped > 0 && self::continuesUrl($line, $offset)) {
            return true;
        }

        if (\ord($line[$offset]) < 0x80) {
            return self::isAsciiAlnum($line[$offset]);
        }

        return self::isLetterOrNumber($line, $offset);
    }

    /**
     * @psalm-pure
     */
    private static function isLetterOrNumber(string $line, int $offset): bool
    {
        return \preg_match('/[\pL\pN\pM]/uA', $line, $matches, 0, $offset) === 1;
    }

    /**
     * Whether the character at $offset is neither whitespace nor punctuation
     *
     * @psalm-pure
     */
    private static function isHostChar(string $line, int $offset): bool
    {
        return self::hostCharLength($line, $offset) > 0;
    }

    /**
     * Returns the byte length of the host character at $offset (or of the whole run of them, if non-ASCII), or 0 if
     * it's whitespace or punctuation
     *
     * @psalm-pure
     */
    private static function hostCharLength(string $line, int $offset): int
    {
        $byte = \ord($line[$offset]);
        if ($byte < 0x80) {
            $isSpace       = $byte === 0x09 || $byte === 0x0A || $byte === 0x0C || $byte === 0x0D || $byte === 0x20;
            $isPunctuation = ($byte >= 0x21 && $byte <= 0x2F) || ($byte >= 0x3A && $byte <= 0x40) || ($byte >= 0x5B && $byte <= 0x60) || ($byte >= 0x7B && $byte <= 0x7E);

            return $isSpace || $isPunctuation ? 0 : 1;
        }

        if (\preg_match('/[^\x00-\x7F\p{P}\x{A0}\x{1680}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]++/uA', $line, $matches, 0, $offset) !== 1) {
            return 0;
        }

        return \strlen($matches[0]);
    }

    /**
     * @psalm-pure
     */
    private static function isAsciiAlnum(string $c): bool
    {
        return ($c >= 'a' && $c <= 'z') || ($c >= 'A' && $c <= 'Z') || ($c >= '0' && $c <= '9');
    }
}

<?php

namespace App\Helpers;

use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use Throwable;

/**
 * Takes the private parts of URLs out of text that is logged or shown.
 */
class UrlRedactor
{
    /**
     * The message of an exception, without the private parts of its URLs.
     */
    public static function message(Throwable $e): string
    {
        return match (true) {
            // Where the URL in this one ends is not clear, as it may hold spaces
            $e instanceof MalformedUriException => 'The address is not a valid URL.',
            // Without "http://" the start of the user info is taken for the scheme
            str_starts_with($e->getMessage(), "The scheme '")
                => 'The address has to start with http:// or https://.',
            // Has the whole value, such as an API key that ends in a line break
            str_ends_with($e->getMessage(), '" is not valid header value.')
                => 'A header has a character that cannot be sent.',
            // The text has the start of the answer, which may repeat an API key
            $e instanceof BadResponseException => sprintf(
                'The server answered with status %d to %s %s',
                $e->getResponse()->getStatusCode(),
                $e->getRequest()->getMethod(),
                self::url((string) $e->getRequest()->getUri())
            ),
            default => self::clean($e->getMessage()),
        };
    }

    /**
     * $url with only its scheme, host and port. Unlike clean() this is for text
     * that is nothing but a URL, so a space or a quote does not end it. One
     * without a scheme needs a port, as it may be no more than a path.
     */
    public static function url(string $url): string
    {
        $url = preg_replace('~[\s"<>`]+~', '%20', trim($url));

        if (preg_match('~^[a-z][a-z0-9+.-]*://~i', $url) === 1) {
            return self::clean($url);
        }

        return preg_match('~^[a-z0-9._-]+:\d+(?=[/?#]|$)~iD', $url, $match) === 1 ? $match[0] : '...';
    }

    /**
     * $text with only the scheme, host and port of each URL in it. The user
     * info, the path and the query can all hold a password or an API key.
     *
     * Only the first line is kept: the lines after it may be from an answer.
     * An apostrophe does not end a URL, as Guzzle leaves it as it is in one.
     */
    public static function clean(string $text): string
    {
        $text = strtok($text, "\r\n") ?: '';

        // Part of each cURL error, and not a URL that was asked for
        $text = preg_replace('~ \(see https://curl\.\S+\)~', '', $text);

        $text = preg_replace_callback(
            '~\b([a-z][a-z0-9+.-]*://)([^\s"<>`]*)~i',
            function (array $match) {
                // An "@" further on belongs to a password with a "/" in it
                $authority = strcspn($match[2], '/?#\\');
                $rest = substr($match[2], $authority);
                $host = preg_replace('~^.*@~', '', substr($match[2], 0, $authority));

                return $match[1] . (self::isHost($host) && ! str_contains(strtok($rest, '?#') ?: '', '@')
                    ? $host
                    : '...');
            },
            $text
        );

        // The same for an address without a scheme, as far as it can be told
        // from other text: by its user info, its port or its query. The first
        // pattern starts at the start of a word only, as PCRE gives up on a
        // long one otherwise.
        return preg_replace(
            [
                '~(?<![^\s"<>`])[^\s"<>`:]*+:[^\s"<>`]*@([^\s"<>`/?#]*)[^\s"<>`]*~',
                '~(:\d+)/[^\s"<>`]*~',
                '~\?[^\s"<>`]*=[^\s"<>`]*~',
            ],
            ['$1', '$1', ''],
            $text
        );
    }

    private static function isHost(string $host): bool
    {
        // What follows the URL in the text, such as a bracket, may be part of it.
        // No name has a "%", but encoded user info does.
        return preg_match('~^(\[[0-9a-f:.%]+\]|[^:%\[\]]+)(:\d*)?[\'),.;]*$~i', $host) === 1;
    }
}

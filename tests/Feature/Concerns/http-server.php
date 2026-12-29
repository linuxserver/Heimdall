<?php

/**
 * The pages of the web server that RunsServers starts. This file runs in
 * PHP's built-in web server, not in PHPUnit.
 */

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

/** Sends $bytes bytes, one part at a time, until the client goes away. */
$send = function (int $bytes): void {
    $part = str_repeat('x', 65536);
    for ($sent = 0; $sent < $bytes; $sent += strlen($part)) {
        echo $part;
        flush();
    }
};

switch ($path) {
    case '/endless-page':
        echo '<title>Long page</title>';
        $send(PHP_INT_MAX);
        break;

    case '/bytes':
        $send((int) $_GET['n']);
        break;

    case '/compressed':
        // 64 MB that fit in 64 KB
        header('Content-Encoding: gzip');
        $deflate = deflate_init(ZLIB_ENCODING_GZIP);
        $body = deflate_add($deflate, '<title>Compressed page</title>', ZLIB_NO_FLUSH);
        for ($i = 0; $i < 64; $i++) {
            $body .= deflate_add($deflate, str_repeat(' ', 1024 * 1024), ZLIB_NO_FLUSH);
        }
        echo $body . deflate_add($deflate, '', ZLIB_FINISH);
        break;

    default:
        echo 'ready';
}

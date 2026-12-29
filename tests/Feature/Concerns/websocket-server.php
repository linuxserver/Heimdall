<?php

/**
 * A TrueNAS that lets everybody in and answers each call with "pong". This file
 * runs on its own, not in PHPUnit: php websocket-server.php <port>
 */

require __DIR__ . '/../../../vendor/autoload.php';

$server = new WebSocket\Server((int) $argv[1]);
$server
    ->addMiddleware(new WebSocket\Middleware\CloseHandler())
    ->onText(function ($server, $connection, $message) {
        $call = json_decode($message->getContent());
        $connection->text(json_encode([
            'jsonrpc' => '2.0',
            'id' => $call->id,
            'result' => $call->method === 'auth.login_with_api_key' ? true : 'pong',
        ]));
    })
    ->start();

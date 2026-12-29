<?php

namespace Tests\Feature\Concerns;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Servers on this machine, for what a mock handler cannot show: the address
 * that is connected to, and how much of an answer is read. Each one starts when
 * it is first asked for and ends with the test class.
 */
trait RunsServers
{
    /** @var array<string, array{Process, int}> */
    private static array $servers = [];

    /**
     * The address of a page of http-server.php.
     */
    private static function httpUrl(string $path, string $host = '127.0.0.1'): string
    {
        $port = self::serverPort('http', fn (int $port) => ['-S', "127.0.0.1:{$port}", __DIR__ . '/http-server.php']);

        return "http://{$host}:{$port}{$path}";
    }

    /**
     * The address of websocket-server.php.
     */
    private static function webSocketUrl(string $host = '127.0.0.1'): string
    {
        $port = self::serverPort('websocket', fn (int $port) => [__DIR__ . '/websocket-server.php', (string) $port]);

        return "http://{$host}:{$port}";
    }

    /**
     * @param callable(int): string[] $arguments PHP's own, for a port
     */
    private static function serverPort(string $name, callable $arguments): int
    {
        if (isset(self::$servers[$name])) {
            return self::$servers[$name][1];
        }

        // Port 0 asks the system for a free one
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $process = new Process([PHP_BINARY, ...$arguments($port)], timeout: null);
        $process->disableOutput();
        $process->start();
        self::$servers[$name] = [$process, $port];

        for ($i = 0; $i < 400; $i++) {
            $socket = @stream_socket_client("tcp://127.0.0.1:{$port}", $code, $error, 1);
            if ($socket !== false) {
                fclose($socket);

                return $port;
            }
            usleep(25000);
        }

        throw new RuntimeException("The {$name} server for the tests did not start.");
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$servers as [$process]) {
            $process->stop(0);
        }
        self::$servers = [];

        parent::tearDownAfterClass();
    }
}

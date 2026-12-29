<?php

namespace Tests\Feature;

use App\Helpers\TrueNASWebSocketClient;
use Tests\TestCase;

class TrueNASWebSocketClientTest extends TestCase
{
    private function connectionError(string $url): string
    {
        try {
            (new TrueNASWebSocketClient($url, 's3cret'))->connect();
        } catch (\Exception $e) {
            return $e->getMessage();
        }

        $this->fail("Connected to {$url}");
    }

    public function test_an_error_names_the_host_but_not_the_credentials(): void
    {
        $error = $this->connectionError('http://me:s3cret@127.0.0.1:1/s3cret?key=s3cret');

        $this->assertStringContainsString('Could not open socket to "tcp://127.0.0.1:1"', $error);
        $this->assertStringNotContainsString('s3cret', $error);
    }
}

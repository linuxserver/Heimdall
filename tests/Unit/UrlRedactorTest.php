<?php

namespace Tests\Unit;

use App\Helpers\UrlRedactor;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UrlRedactorTest extends TestCase
{
    public static function texts(): array
    {
        return [
            'curl error' => [
                'cURL error 6: Could not resolve host: nas (see https://curl.se/libcurl/c/libcurl-errors.html)'
                    . ' for https://nas:8080/api?apikey=s3cret',
                'cURL error 6: Could not resolve host: nas for https://nas:8080',
            ],
            'answer after the message' => [
                "Client error: `GET http://nas/x?t=s3cret` resulted in a `401 Unauthorized` response:\n{s3cret}",
                'Client error: `GET http://nas` resulted in a `401 Unauthorized` response:',
            ],
            'path' => ['http://nas/api/s3cret/movies', 'http://nas'],
            'fragment' => ['http://nas#s3cret', 'http://nas'],
            'user info' => ['http://me:s3cret@nas:80/', 'http://nas:80'],
            'user only' => ['wss://s3cret@nas', 'wss://nas'],
            'password with a slash' => ['http://me:s3/cret@nas/', 'http://...'],
            'password with a question mark' => ['http://me:s3?cret@nas/', 'http://...'],
            'password with an at sign' => ['http://me:s3@cret@nas/', 'http://nas'],
            'ipv6' => ['http://[fd00::1]:80/s3cret', 'http://[fd00::1]:80'],
            'two' => ['"http://a/s3cret", http://b/s3cret', '"http://a", http://b'],
            'query only' => ['/api?token=s3cret failed', '/api failed'],
            'no url' => ['Is it on? Try port 80 = http', 'Is it on? Try port 80 = http'],
            'nothing' => ['', ''],
        ];
    }

    #[DataProvider('texts')]
    public function test_only_the_host_of_a_url_is_left(string $text, string $expected): void
    {
        $this->assertSame($expected, UrlRedactor::clean($text));
    }

    public function test_a_url_that_cannot_be_read_is_left_out(): void
    {
        try {
            new Uri('http://nas:port/?key=my s3cret');
            $this->fail('Expected MalformedUriException');
        } catch (MalformedUriException $e) {
            $this->assertStringContainsString('s3cret', $e->getMessage());
            $this->assertSame('The address is not a valid URL.', UrlRedactor::message($e));
        }
    }
}

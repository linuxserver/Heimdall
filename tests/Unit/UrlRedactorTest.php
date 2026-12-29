<?php

namespace Tests\Unit;

use App\Helpers\UrlRedactor;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Uri;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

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
            'encoded user info' => ['http://me%3As3cret%40nas/', 'http://...'],
            'ipv6' => ['http://[fd00::1]:80/s3cret', 'http://[fd00::1]:80'],
            'two' => ['"http://a/s3cret", http://b/s3cret', '"http://a", http://b'],
            'apostrophe' => ["`GET http://nas/it's3cret?p=it's3cret` failed", '`GET http://nas` failed'],
            'within apostrophes' => ["Cannot open 'http://nas:80/s3cret' now", "Cannot open 'http://nas:80 now"],
            'before other text' => ["'http://a:80', (http://b:80), http://c:80.", "'http://a:80', (http://b:80), http://c:80."],
            'query only' => ['/api?token=s3cret failed', '/api failed'],
            'query only, apostrophe' => ["/api?token=it's3cret failed", '/api failed'],
            'user info without a scheme' => ['No answer from me:s3cret@nas/s3cret', 'No answer from nas'],
            'path without a scheme' => ['No answer from nas:80/api/s3cret (x)', 'No answer from nas:80 (x)'],
            'everything without a scheme' => ['me:s3cret@nas:80/s3cret?key=s3cret failed', 'nas:80 failed'],
            'no url' => ['Is it on? Try port 80 = http', 'Is it on? Try port 80 = http'],
            'nothing' => ['', ''],
        ];
    }

    #[DataProvider('texts')]
    public function test_only_the_host_of_a_url_is_left(string $text, string $expected): void
    {
        $this->assertSame($expected, UrlRedactor::clean($text));
    }

    public function test_a_long_word_does_not_stop_the_redaction(): void
    {
        // Without its compiler PCRE gives up after a number of steps
        $code = <<<'PHP'
            require 'vendor/autoload.php';
            echo App\Helpers\UrlRedactor::clean('@' . str_repeat(':', 5000) . ' me:s3cret@nas');
            PHP;
        $process = new Process([PHP_BINARY, '-d', 'pcre.jit=0', '-r', $code], dirname(__DIR__, 2));

        $this->assertSame('@' . str_repeat(':', 5000) . ' nas', $process->mustRun()->getOutput());
    }

    public function test_an_error_answer_is_told_by_its_status(): void
    {
        $request = new Request('GET', 'http://me:s3cret@nas:80/s3cret?key=s3cret');

        foreach ([401, 503] as $status) {
            $e = RequestException::create($request, new Response($status, [], '{"key":"s3cret"}', '1.1', 's3cret'));

            $this->assertSame(
                "The server answered with status {$status} to GET http://nas",
                UrlRedactor::message($e)
            );
        }
    }

    public function test_nothing_ends_text_that_is_one_url(): void
    {
        foreach (['"', '<', '>', '`'] as $character) {
            $this->assertSame('http://nas:80', UrlRedactor::url("http://nas:80/x?key=my{$character}s3cret"));
            $this->assertSame('http://nas', UrlRedactor::url("http://me:my{$character}s3cret@nas/"));
        }

        $this->assertSame('http://nas:80', UrlRedactor::url(' http://nas:80/my s3cret/x?key=my s3cret'));
        $this->assertSame('http://nas', UrlRedactor::url('http://me:my s3cret@nas/'));
    }

    public function test_a_url_without_a_scheme_keeps_its_host_and_port(): void
    {
        $this->assertSame('192.168.1.10:80', UrlRedactor::url('192.168.1.10:80'));
        $this->assertSame('nas:80', UrlRedactor::url('nas:80/s3cret?key=s3cret'));
        $this->assertSame('...', UrlRedactor::url('s3cret:123@nas:80/'));
    }

    public function test_a_path_without_a_host_is_left_out(): void
    {
        foreach (['api/s3cret/x', '/s3cret?key=s3cret', 'nas/s3cret', ''] as $url) {
            $this->assertSame('...', UrlRedactor::url($url));
        }
    }

    public function test_a_header_that_cannot_be_sent_is_left_out(): void
    {
        foreach (["Bearer s3cret\n", "s3cret\x01"] as $value) {
            try {
                new Request('GET', 'http://nas/', ['Authorization' => $value]);
                $this->fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('s3cret', $e->getMessage());
                $this->assertSame('A header has a character that cannot be sent.', UrlRedactor::message($e));
            }
        }
    }

    public function test_an_address_without_a_scheme_does_not_name_its_user(): void
    {
        try {
            (new Client())->get('me:s3cret@nas:80/');
            $this->fail('An address without a scheme was requested.');
        } catch (RequestException $e) {
            $this->assertStringContainsString("'me'", $e->getMessage());
            $this->assertSame('The address has to start with http:// or https://.', UrlRedactor::message($e));
        }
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

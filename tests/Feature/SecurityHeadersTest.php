<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public static function responses(): array
    {
        return [
            'a page' => ['/', 200],
            'JSON' => ['/get_stats/1', 200],
            'a redirect' => ['/home', 302],
            'a missing page' => ['/no/such/page', 404],
            'the framework health check' => ['/up', 200],
        ];
    }

    #[DataProvider('responses')]
    public function test_every_response_has_the_headers(string $uri, int $status): void
    {
        $response = $this->get($uri);

        $response->assertStatus($status);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'same-origin');
        // Heimdall is shown inside other dashboards
        $response->assertHeaderMissing('X-Frame-Options');
        $response->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_a_failing_page_has_the_headers(): void
    {
        Route::get('/fails', fn () => throw new \RuntimeException('boom'));

        $response = $this->get('/fails');

        $response->assertStatus(500);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'same-origin');
    }

    public function test_a_header_the_response_already_has_is_kept(): void
    {
        Route::get('/private', fn () => response('ok')->header('Referrer-Policy', 'no-referrer'));

        $response = $this->get('/private');

        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}

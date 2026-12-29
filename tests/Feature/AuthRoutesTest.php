<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Logging in is all there is: Heimdall has no page to register or to reset a
 * password by mail.
 */
class AuthRoutesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public static function passwordResetRoutes(): array
    {
        return [
            'request form' => ['GET', '/password/reset'],
            'send the mail' => ['POST', '/password/email'],
            'reset form' => ['GET', '/password/reset/token'],
            'reset' => ['POST', '/password/reset'],
        ];
    }

    #[DataProvider('passwordResetRoutes')]
    public function test_there_is_no_password_reset(string $method, string $uri): void
    {
        $this->call($method, $uri, ['email' => 'admin@test.com'])->assertNotFound();
    }

    public function test_the_login_page_works_without_a_link_to_a_password_reset(): void
    {
        $this->assertTrue(Route::has('login'));
        $this->assertTrue(Route::has('logout'));

        $this->get('/login')->assertOk()
            ->assertSee('action="'.route('login').'"', false)
            ->assertDontSee('password/reset');
    }

    public function test_the_configured_address_is_the_root_of_every_link(): void
    {
        $this->assertSame('http://localhost', url(''));

        // The environment is not read any more once the config is cached
        config(['app.url' => 'http://heimdall.example']);
        (new AppServiceProvider($this->app))->boot();

        $this->assertSame('http://heimdall.example', url(''));
    }

    public function test_the_default_address_leaves_the_root_to_the_request(): void
    {
        config(['app.url' => 'http://localhost']);
        (new AppServiceProvider($this->app))->boot();

        $this->get('http://192.168.1.10/login')->assertOk()
            ->assertSee('action="http://192.168.1.10/login"', false);
    }
}

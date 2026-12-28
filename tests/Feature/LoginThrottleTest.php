<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustProxies;
use App\Services\LoginAttempts;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * The login form allows LoginAttempts::MAX password attempts per user per
 * minute, however the client presents its IP.
 */
class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'S3cretPass!';

    protected function setUp(): void
    {
        parent::setUp();

        // The test client counts as a proxy, so the client IP comes from
        // X-Forwarded-For.
        TrustProxies::at('127.0.0.1');

        $this->seed();

        $user = User::find(1);
        $user->password = Hash::make(self::PASSWORD);
        $user->save();
    }

    private function postLogin(string $password, string $forwardedFor): void
    {
        $this->withHeaders(['X-Forwarded-For' => $forwardedFor])
            ->post('/login', ['password' => $password]);
    }

    public function test_a_new_forwarded_ip_per_guess_does_not_reset_the_limit(): void
    {
        // Behind a trusted proxy that passes on the client's own header, the
        // client IP is whatever the client says it is.
        for ($i = 1; $i <= LoginAttempts::MAX; $i++) {
            $this->postLogin('guess'.$i, '203.0.113.'.$i);
        }

        $this->postLogin(self::PASSWORD, '203.0.113.99');

        $this->assertGuest();
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('username'));
    }

    public function test_correct_password_is_accepted_within_the_limit(): void
    {
        for ($i = 1; $i < LoginAttempts::MAX; $i++) {
            $this->postLogin('guess'.$i, '203.0.113.'.$i);
        }

        $this->postLogin(self::PASSWORD, '203.0.113.99');

        $this->assertAuthenticated();
        $this->assertSame(0, RateLimiter::attempts('login-form|1'));
    }

    public function test_a_user_whose_name_differs_only_in_case_has_its_own_limit(): void
    {
        // SQLite's unique index on username is case-sensitive, so both exist.
        $other = new User;
        $other->username = strtoupper(User::find(1)->username);
        $other->email = 'other@example.com';
        $other->password = Hash::make(self::PASSWORD);
        $other->save();

        for ($i = 1; $i <= LoginAttempts::MAX; $i++) {
            $this->postLogin('guess'.$i, '203.0.113.'.$i);
        }

        $this->withSession(['current_user' => $other]);
        $this->postLogin(self::PASSWORD, '203.0.113.99');

        $this->assertAuthenticatedAs($other);
    }
}

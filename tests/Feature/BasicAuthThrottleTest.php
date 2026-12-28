<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustProxies;
use App\Services\LoginAttempts;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * HTTP Basic credentials are checked by a view composer on every rendered
 * page. They must be throttled like the login form, otherwise any page is an
 * unlimited password-guessing endpoint.
 */
class BasicAuthThrottleTest extends TestCase
{
    use RefreshDatabase;

    // The colon checks the header is split at the first colon only.
    private const PASSWORD = 'S3cret:Pass!';

    private string $username;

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

        $this->username = $user->username;
    }

    private function getWithBasicAuth(string $password, array $headers = []): void
    {
        $this->withBasicAuth($this->username, $password)
            ->withHeaders($headers)
            ->get('/login')
            ->assertStatus(200);
    }

    public function test_correct_basic_credentials_log_in(): void
    {
        $this->getWithBasicAuth(self::PASSWORD);

        $this->assertAuthenticated();
    }

    public function test_wrong_basic_credentials_do_not_log_in(): void
    {
        $this->getWithBasicAuth('wrong');

        $this->assertGuest();
    }

    public function test_correct_password_is_refused_once_the_limit_is_used_up(): void
    {
        // Behind a trusted proxy that passes on the client's own header, the
        // client IP is whatever the client says it is, so a new value per
        // guess must not reset the limit.
        for ($i = 1; $i <= LoginAttempts::MAX; $i++) {
            $this->getWithBasicAuth('guess'.$i, ['X-Forwarded-For' => '203.0.113.'.$i]);
        }

        $this->getWithBasicAuth(self::PASSWORD, ['X-Forwarded-For' => '203.0.113.99']);

        $this->assertGuest();
    }

    public function test_each_request_counts_as_one_attempt(): void
    {
        // A page renders several views. If each one re-tried the credentials,
        // MAX - 1 wrong requests would already exhaust the limit.
        for ($i = 1; $i < LoginAttempts::MAX; $i++) {
            $this->getWithBasicAuth('guess'.$i);
        }

        $this->getWithBasicAuth(self::PASSWORD);

        $this->assertAuthenticated();
    }

    public function test_php_auth_request_headers_are_ignored(): void
    {
        // Symfony maps these client headers onto the Basic credentials too;
        // only the Authorization header or the server may supply them.
        $this->withHeaders(['Php-Auth-User' => $this->username, 'Php-Auth-Pw' => self::PASSWORD])
            ->get('/login')
            ->assertStatus(200);

        $this->assertGuest();
    }

    public function test_non_basic_authorization_header_is_ignored(): void
    {
        $this->withHeaders(['Authorization' => 'Bearer abc.def'])
            ->get('/login')
            ->assertStatus(200);

        $this->assertGuest();
    }
}

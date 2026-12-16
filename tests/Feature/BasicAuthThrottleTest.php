<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * HTTP Basic credentials are checked by a view composer on every rendered
 * page. They must be throttled like the login form, otherwise any page is an
 * unlimited password-guessing endpoint.
 *
 * The composer reads $_SERVER directly, so the credentials are set there
 * rather than through request headers.
 */
class BasicAuthThrottleTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'S3cretPass!';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $user = User::find(1);
        $user->password = Hash::make(self::PASSWORD);
        $user->save();
    }

    protected function tearDown(): void
    {
        unset($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'], $_SERVER['HTTP_AUTHORIZATION']);

        parent::tearDown();
    }

    private function getWithBasicAuth(string $password, array $headers = []): void
    {
        $_SERVER['PHP_AUTH_USER'] = User::find(1)->username;
        $_SERVER['PHP_AUTH_PW'] = $password;

        $this->withHeaders($headers)->get('/login')->assertStatus(200);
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

    public function test_correct_password_is_refused_after_five_wrong_guesses(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->getWithBasicAuth('guess'.$i);
        }

        $this->getWithBasicAuth(self::PASSWORD);

        $this->assertGuest();
    }

    public function test_each_request_counts_as_one_attempt(): void
    {
        // A page renders several views. If each one re-tried the credentials,
        // four wrong requests would already exhaust the limit.
        for ($i = 1; $i <= 4; $i++) {
            $this->getWithBasicAuth('guess'.$i);
        }

        $this->getWithBasicAuth(self::PASSWORD);

        $this->assertAuthenticated();
    }

    public function test_a_new_forwarded_ip_per_guess_does_not_reset_the_limit(): void
    {
        // Requests from a trusted proxy range (here 127.0.0.1) take their
        // client IP from X-Forwarded-For, which the attacker controls.
        for ($i = 1; $i <= 5; $i++) {
            $this->getWithBasicAuth('guess'.$i, ['X-Forwarded-For' => '203.0.113.'.$i]);
        }

        $this->getWithBasicAuth(self::PASSWORD, ['X-Forwarded-For' => '203.0.113.99']);

        $this->assertGuest();
    }

    public function test_basic_header_password_may_contain_a_colon(): void
    {
        $user = User::find(1);
        $user->password = Hash::make('pa:ss:word');
        $user->save();

        $_SERVER['HTTP_AUTHORIZATION'] = 'Basic '.base64_encode($user->username.':pa:ss:word');

        $this->get('/login')->assertStatus(200);

        $this->assertAuthenticated();
    }

    public function test_non_basic_authorization_header_is_ignored(): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer abc.def';

        $this->get('/login')->assertStatus(200);

        $this->assertGuest();
    }
}

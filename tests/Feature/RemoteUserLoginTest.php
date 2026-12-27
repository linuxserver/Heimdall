<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * REMOTE_USER is the login of a web server that has authenticated the visitor
 * itself. nginx also fills it in from a Basic header it has not checked, so
 * with such a header only the password counts.
 */
class RemoteUserLoginTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'S3cretPass!';

    private string $username;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $user = User::find(1);
        $user->password = Hash::make(self::PASSWORD);
        $user->save();

        $this->username = $user->username;
    }

    private function getAsRemoteUser(array $server): void
    {
        $this->withServerVariables(['REMOTE_USER' => $this->username] + $server)
            ->get('/login')
            ->assertStatus(200);
    }

    public static function withoutBasicHeader(): array
    {
        return [
            'no authorization at all' => [[]],
            // What the official image's fastcgi parameters send
            'empty PHP_AUTH_USER' => [['PHP_AUTH_USER' => '', 'PHP_AUTH_PW' => '']],
            'another scheme' => [['HTTP_AUTHORIZATION' => 'Bearer abc.def']],
            // Apache's PHP module, for a login Apache made without a Basic header
            'PHP_AUTH_USER without PHP_AUTH_PW' => [['PHP_AUTH_USER' => 'admin']],
        ];
    }

    #[DataProvider('withoutBasicHeader')]
    public function test_remote_user_logs_in_without_a_basic_header(array $server): void
    {
        $this->getAsRemoteUser($server);

        $this->assertAuthenticatedAs(User::find(1));
        $this->assertSame(1, session('current_user')->id);
    }

    public function test_an_unknown_remote_user_is_not_logged_in(): void
    {
        $this->username = 'nobody';

        $this->getAsRemoteUser([]);

        $this->assertGuest();
    }

    public static function basicHeaders(): array
    {
        $headers = [
            'empty password' => 'Basic '.base64_encode('admin:'),
            'no colon' => 'Basic '.base64_encode('admin'),
            'empty username' => 'Basic '.base64_encode(':secret'),
            'no credentials' => 'Basic',
            'lower case scheme' => 'basic '.base64_encode('admin:'),
            'upper case scheme' => 'BASIC '.base64_encode('admin'),
            'wrong password' => 'Basic '.base64_encode('admin:wrong'),
        ];

        $cases = [];
        foreach ($headers as $name => $header) {
            $cases[$name] = [['HTTP_AUTHORIZATION' => $header]];
            $cases[$name.', redirected copy'] = [['REDIRECT_HTTP_AUTHORIZATION' => $header]];
            $cases[$name.', empty PHP_AUTH_USER'] = [['HTTP_AUTHORIZATION' => $header, 'PHP_AUTH_USER' => '', 'PHP_AUTH_PW' => '']];
        }

        // A server that keeps the header to itself and passes on what it held
        $cases['PHP_AUTH_USER and an empty PHP_AUTH_PW'] = [['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => '']];

        // The official image fills in PHP_AUTH_PW with the whole header, which
        // PHP only replaces when the header holds a password
        $header = $headers['empty password'];
        $cases['empty password, official image'] = [[
            'HTTP_AUTHORIZATION' => $header,
            'PHP_AUTH_USER' => 'admin',
            'PHP_AUTH_PW' => $header,
        ]];

        return $cases;
    }

    #[DataProvider('basicHeaders')]
    public function test_remote_user_is_ignored_with_a_basic_header(array $server): void
    {
        $this->assertSame('admin', $this->username);

        $this->getAsRemoteUser($server);

        $this->assertGuest();
    }

    public function test_the_correct_basic_password_still_logs_in(): void
    {
        $this->withBasicAuth($this->username, self::PASSWORD)->getAsRemoteUser([]);

        $this->assertAuthenticatedAs(User::find(1));
    }
}

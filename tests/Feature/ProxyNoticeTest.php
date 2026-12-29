<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustProxies;
use App\Item;
use App\Providers\AppServiceProvider;
use App\Setting;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * The notice that TRUSTED_PROXIES is missing the reverse proxy, for a proxy
 * that takes HTTPS and passes requests on over plain HTTP.
 */
class ProxyNoticeTest extends TestCase
{
    use InteractsWithRoles;
    use RefreshDatabase;

    private const NOTICE = 'id="proxy-notice"';

    private const PROXY = '172.18.0.5';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // One from the .env file of whoever runs the tests
        putenv('TRUSTED_PROXIES');
        unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);

        $this->seed();
        $this->admin = User::find(1);
        $this->withServerVariables(['REMOTE_ADDR' => self::PROXY]);
    }

    protected function tearDown(): void
    {
        putenv('FORCE_HTTPS');
        unset($_ENV['FORCE_HTTPS'], $_SERVER['FORCE_HTTPS']);

        parent::tearDown();
    }

    /**
     * A page as the proxy asks for it. With a path only, the test client would
     * use the scheme of the last links, which can be https.
     */
    private function open(string $path, array $headers = ['X-Forwarded-Proto' => 'https'], string $root = 'http://localhost'): TestResponse
    {
        return $this->get($root.$path, $headers);
    }

    private function assertTellsAdmin(TestResponse $response, string $address = self::PROXY): void
    {
        $response->assertOk()
            ->assertSee(self::NOTICE, false)
            ->assertSee('TRUSTED_PROXIES')
            ->assertSee(__('app.proxy.address', ['address' => $address]))
            ->assertSee('href="https://github.com/linuxserver/Heimdall#trusted-proxies"', false)
            ->assertDontSee(__('app.proxy.login'));
    }

    private function assertTellsVisitor(TestResponse $response): void
    {
        $response->assertOk()
            ->assertSee(self::NOTICE, false)
            ->assertSee('TRUSTED_PROXIES')
            ->assertSee(__('app.proxy.login'))
            ->assertSee('href="https://github.com/linuxserver/Heimdall#trusted-proxies"', false)
            ->assertDontSee(self::PROXY);
    }

    private function assertTellsNothing(TestResponse $response): void
    {
        $response->assertOk()
            ->assertDontSee(self::NOTICE, false)
            ->assertDontSee('TRUSTED_PROXIES')
            ->assertDontSee(self::PROXY);
    }

    private function setPassword(array $attributes = []): void
    {
        $this->admin->forceFill($attributes + ['password' => Hash::make('secret')])->save();
    }

    public static function pagesOfTheAdmin(): array
    {
        return [['/'], ['/items'], ['/settings'], ['/users'], ['/tags/create']];
    }

    #[DataProvider('pagesOfTheAdmin')]
    public function test_the_admin_is_told_which_address_to_trust(string $path): void
    {
        $this->assertTellsAdmin($this->open($path));

        $this->setPassword();
        $this->actingAs($this->admin->fresh());
        $this->assertTellsAdmin($this->open($path));
    }

    public function test_the_notice_comes_first_and_needs_no_styles_or_scripts(): void
    {
        foreach (['/', '/userselect'] as $path) {
            $html = $this->open($path)->getContent();

            $this->assertMatchesRegularExpression('~<body>\s*<div id="proxy-notice"~', $html, $path);
            $notice = strstr(strstr($html, '<div id="proxy-notice"'), '<div id="app"', true);
            // Scripts fade messages out in here
            $this->assertStringNotContainsString('message-container', $notice, $path);
            $this->assertDoesNotMatchRegularExpression('~<(script|style|button)|style=|hidden~', $notice, $path);
        }
    }

    public function test_the_address_is_the_one_that_connected_and_is_escaped(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '<b>10.0.0.9']);

        $response = $this->open('/', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.7', 'X-Real-IP' => '203.0.113.7']);

        $this->assertTellsAdmin($response, '<b>10.0.0.9');
        $response->assertDontSee('<b>10.0.0.9', false)->assertDontSee('203.0.113.7');
    }

    public static function pagesToLogInOn(): array
    {
        return [['/login'], ['/userselect']];
    }

    #[DataProvider('pagesToLogInOn')]
    public function test_a_visitor_who_has_to_log_in_is_told_without_the_address(string $path): void
    {
        $this->setPassword();

        $this->assertTellsVisitor($this->open($path));
        $this->assertTellsNothing($this->open($path, []));
    }

    #[DataProvider('pagesToLogInOn')]
    public function test_no_address_is_shown_there_without_a_password_either(string $path): void
    {
        $this->assertTellsVisitor($this->open($path));
    }

    public function test_the_login_form_is_sent_to_http_until_the_proxy_is_trusted(): void
    {
        $this->setPassword();

        $this->open('/login')->assertSee('action="http://localhost/login"', false);

        TrustProxies::at(self::PROXY);
        $this->open('/login')
            ->assertSee('action="https://localhost/login"', false)
            ->assertDontSee(self::NOTICE, false);
    }

    public function test_a_public_dashboard_does_not_show_it_to_visitors(): void
    {
        $this->setPassword(['public_front' => 1]);
        Item::factory()->create(['title' => 'Media', 'url' => 'media', 'type' => 1, 'user_id' => 1]);

        $this->assertTellsNothing($this->open('/'));
        $this->assertTellsNothing($this->open('/tag/media'));

        $this->actingAs($this->admin->fresh());
        $this->assertTellsAdmin($this->open('/'));
    }

    public function test_another_user_does_not_see_it(): void
    {
        foreach ([null, Hash::make('secret')] as $password) {
            $user = User::factory()->create(['password' => $password]);
            $this->get('/userselect/'.$user->id)->assertRedirect();
            if ($password) {
                Auth::login($user);
            }

            $this->assertTellsNothing($this->open('/'));
            $this->assertTellsNothing($this->open('/items'));
        }
    }

    public function test_in_roles_mode_it_is_for_the_admin_role(): void
    {
        $this->enableRolesMode();

        // The login page is there without its form
        foreach (['/', '/login'] as $path) {
            $this->assertTellsAdmin($this->open($path, $this->rolesHeaders('media,admin') + ['X-Forwarded-Proto' => 'https']));
            $this->assertTellsNothing($this->open($path, $this->rolesHeaders('media') + ['X-Forwarded-Proto' => 'https']));
            $this->assertTellsNothing($this->open($path, $this->rolesHeaders(null) + ['X-Forwarded-Proto' => 'https']));
        }
    }

    public function test_a_trusted_proxy_ends_it(): void
    {
        TrustProxies::at('10.0.0.0/8');
        $this->assertTellsAdmin($this->open('/'));

        foreach (['172.18.0.0/16', '*'] as $proxies) {
            TrustProxies::at($proxies);
            $this->assertTellsNothing($this->open('/'));
            $this->assertTellsNothing($this->open('/userselect'));
        }
    }

    public function test_there_is_none_with_force_https(): void
    {
        putenv('FORCE_HTTPS=true');
        $_ENV['FORCE_HTTPS'] = $_SERVER['FORCE_HTTPS'] = 'true';
        (new AppServiceProvider($this->app))->boot();

        $this->assertTellsNothing($this->open('/'));
        $this->assertTellsNothing($this->open('/userselect'));
    }

    public function test_logging_in_with_force_https_stays_on_https(): void
    {
        URL::forceScheme('https');

        $this->assertAddressAfterLogin('https://localhost/items?a=1');
    }

    public function test_logging_in_over_plain_http_stays_on_http(): void
    {
        $this->assertAddressAfterLogin('http://localhost/items?a=1');
    }

    public function test_logging_in_with_force_https_goes_to_the_host_and_port_of_app_url(): void
    {
        URL::forceScheme('https');
        URL::forceRootUrl('http://heimdall.example:8443');

        $this->assertAddressAfterLogin('https://heimdall.example:8443/items?a=1');
    }

    /**
     * The session is the same on every port of a host. Port 8080 has no HTTPS.
     */
    public function test_logging_in_leads_back_to_a_page_opened_on_another_port(): void
    {
        $this->assertAddressAfterLogin(
            'http://localhost:8080/items?a=1',
            'http://localhost:8080',
            'https://localhost:8443'
        );
    }

    public function test_force_https_leaves_a_page_opened_on_another_port_alone(): void
    {
        URL::forceScheme('https');

        $this->assertAddressAfterLogin('http://localhost:8080/items?a=1', 'http://localhost:8080');
    }

    /**
     * Logs in at $root, sent there by a page opened at $opened.
     */
    private function assertAddressAfterLogin(
        string $address,
        string $opened = 'http://localhost',
        string $root = 'http://localhost'
    ): void {
        $this->setPassword();

        $this->get($opened.'/items?a=1')->assertRedirect(route('login'));
        $this->get($root.'/login')->assertOk();
        $this->post($root.'/login', ['password' => 'secret'], ['Referer' => route('login')])
            ->assertRedirect(route('login'));
        $this->assertAuthenticatedAs($this->admin);

        $this->get($root.'/login')->assertRedirect()->assertHeader('Location', $address);
    }

    public static function schemes(): array
    {
        return ['FORCE_HTTPS' => ['https'], 'plain http' => ['http']];
    }

    /**
     * Without a Referer the way back is the last page in the session.
     */
    #[DataProvider('schemes')]
    public function test_a_browser_that_sends_no_referer_keeps_the_scheme_too(string $scheme): void
    {
        URL::forceScheme($scheme);
        $this->setPassword();
        $this->get('http://localhost/login')->assertOk();

        foreach (['wrong', 'secret'] as $password) {
            $this->post('http://localhost/login', ['password' => $password])
                ->assertHeader('Location', $scheme.'://localhost/login');
        }
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_switching_user_with_force_https_stays_on_https(): void
    {
        URL::forceScheme('https');
        $this->setPassword();
        $other = User::factory()->create(['password' => Hash::make('secret'), 'public_front' => 0]);

        $this->get('http://localhost/userselect/'.$other->id)->assertHeader('Location', 'https://localhost');
        $this->get('http://localhost/')->assertHeader('Location', 'https://localhost/login');
        $this->get('http://localhost/login')->assertOk();
        $this->post('http://localhost/login', ['password' => 'secret'])
            ->assertHeader('Location', 'https://localhost/login');
        $this->get('http://localhost/login')->assertHeader('Location', 'https://localhost');
        $this->assertAuthenticatedAs($other);

        $this->post('http://localhost/userselect/1')->assertHeader('Location', 'https://localhost');
        $this->get('http://localhost/')->assertHeader('Location', 'https://localhost/login');
    }

    /**
     * The browser would scroll to the password field, past the notice.
     */
    public function test_the_login_page_does_not_scroll_past_the_notice(): void
    {
        $this->setPassword();

        $this->open('/login')->assertSee(self::NOTICE, false)->assertDontSee('autofocus');
        $this->open('/login', [])->assertDontSee(self::NOTICE, false)->assertSee('autofocus');
    }

    public function test_there_is_none_when_the_proxy_uses_https_too(): void
    {
        $this->assertTellsNothing($this->open('/', root: 'https://localhost'));
        $this->assertTellsNothing($this->open('/userselect', root: 'https://localhost'));
    }

    public static function headersOfPlainHttp(): array
    {
        return [
            'no proxy' => [[]],
            'proxy without https' => [['X-Forwarded-Proto' => 'http']],
            'visitor on http, https between proxies' => [['X-Forwarded-Proto' => 'http, https']],
            'empty' => [['X-Forwarded-Proto' => '']],
        ];
    }

    #[DataProvider('headersOfPlainHttp')]
    public function test_there_is_none_for_a_visitor_on_plain_http(array $headers): void
    {
        $this->assertTellsNothing($this->open('/', $headers));
        $this->assertTellsNothing($this->open('/userselect', $headers));
    }

    public function test_the_first_scheme_counts_and_the_header_is_not_shown(): void
    {
        $response = $this->open('/', ['X-Forwarded-Proto' => ' HTTPS , marker']);

        $this->assertTellsAdmin($response);
        $response->assertDontSee('marker');
    }

    public function test_only_the_request_with_the_header_gets_it(): void
    {
        $this->assertTellsAdmin($this->open('/'));
        $this->assertTellsNothing($this->open('/', []));

        $this->assertStringContainsString('private', (string) $this->open('/')->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('proxy', json_encode(session()->all()));
    }

    public function test_answers_to_scripts_do_not_have_it(): void
    {
        $item = Item::factory()->create(['user_id' => 1, 'pinned' => 1]);

        $this->assertTellsNothing($this->open('/search/items'));
        $this->assertTellsNothing($this->open('/health'));
        $this->assertTellsNothing(
            $this->post('/items/pintoggle/'.$item->id.'/true', [], ['X-Forwarded-Proto' => 'https'])
        );
    }

    public function test_a_language_without_the_text_shows_it_in_english(): void
    {
        $title = __('app.proxy.title');
        Setting::where('key', 'language')->update(['value' => 'de']);
        $this->app->setLocale('de');

        $this->open('/')
            ->assertSee('<html lang="de">', false)
            ->assertSee($title)
            ->assertDontSee('app.proxy.');
    }
}

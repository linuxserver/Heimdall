<?php

namespace Tests\Feature;

use App\Helpers\AppSource;
use App\Setting;
use App\SupportedApps;
use App\User;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\FakesAppSource;
use Tests\TestCase;

/**
 * The app source's certificate is checked. Only a self-hosted source may go
 * without, when user 1, the admin, has skip_tls_verification on.
 */
class AppSourceTlsTest extends TestCase
{
    use FakesAppSource;
    use RefreshDatabase;

    private const SHA = '0371d3bff0265d5a33bbcb8d6b06869420acc184';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function skipTlsVerification(?User $user = null, string $value = '1'): void
    {
        $setting = Setting::where('key', 'skip_tls_verification')->first();
        ($user ?? User::find(1))->settings()->save($setting, ['uservalue' => $value]);
    }

    /**
     * The options the list and an archive were requested with.
     */
    private function requestOptions(string $source): array
    {
        config(['app.appsource' => $source]);
        $mock = $this->answerWith(new Response(404), new Response(404));

        SupportedApps::getList();
        $list = $mock->getLastOptions();
        SupportedApps::getFiles((object) ['name' => 'Emby', 'sha' => self::SHA]);
        $this->assertSame(0, $mock->count());

        return [$list, $mock->getLastOptions()];
    }

    private function assertVerified(bool $expected, string $source): void
    {
        foreach ($this->requestOptions($source) as $options) {
            $this->assertSame($expected, $options['verify'], $source);
        }
    }

    public static function defaultSources(): array
    {
        return [
            'as shipped' => ['https://appslist.heimdall.site/'],
            'another case' => ['HTTPS://AppsList.Heimdall.Site/'],
            'with the port' => ['https://appslist.heimdall.site:443/'],
            'as a full domain name' => ['https://appslist.heimdall.site./'],
            'without the slash' => ['https://appslist.heimdall.site'],
            'over http' => ['http://appslist.heimdall.site/'],
        ];
    }

    #[DataProvider('defaultSources')]
    public function test_the_default_source_is_verified(string $source): void
    {
        $this->assertVerified(true, $source);
    }

    #[DataProvider('defaultSources')]
    public function test_the_default_source_is_asked_over_https(string $source): void
    {
        config(['app.appsource' => $source]);
        $mock = $this->answerWith(new Response(404));

        SupportedApps::getList();

        $this->assertSame(AppSource::DEFAULT.'list.json', (string) $mock->getLastRequest()->getUri());
    }

    #[DataProvider('defaultSources')]
    public function test_the_default_source_is_verified_with_the_setting_on(string $source): void
    {
        $this->skipTlsVerification();

        $this->assertVerified(true, $source);
    }

    private function listAfterRedirect(string $source, string $location): ?string
    {
        config(['app.appsource' => $source]);
        $this->answerWith(new Response(301, ['Location' => $location]), new Response(200, [], 'list'));

        return SupportedApps::getList();
    }

    public static function httpsSources(): array
    {
        return ['the default' => [AppSource::DEFAULT], 'self-hosted' => ['HTTPS://heimdall.local/']];
    }

    #[DataProvider('httpsSources')]
    public function test_a_verified_source_only_redirects_to_https(string $source): void
    {
        $this->assertSame('list', $this->listAfterRedirect($source, 'https://other.local/list.json'));
        $this->assertNull($this->listAfterRedirect($source, 'http://other.local/list.json'));
    }

    public function test_a_source_that_is_not_verified_may_redirect_to_http(): void
    {
        $this->assertSame('list', $this->listAfterRedirect('http://heimdall.local/', 'http://other.local/list.json'));

        $this->skipTlsVerification();

        $this->assertSame('list', $this->listAfterRedirect('https://heimdall.local/', 'http://other.local/list.json'));
    }

    public function test_a_self_hosted_source_is_verified(): void
    {
        $this->assertVerified(true, 'https://heimdall.local/');
    }

    public function test_a_self_hosted_source_is_not_verified_with_the_setting_on(): void
    {
        $this->skipTlsVerification();

        $this->assertVerified(false, 'https://heimdall.local/');
    }

    /**
     * Another user than the admin, who is the one that currentUser() gives.
     */
    private function otherUser(bool $inSession): User
    {
        User::query()->update(['public_front' => false]);
        $user = User::factory()->create();
        $user->public_front = ! $inSession;
        $user->save();
        session(['current_user_id' => $inSession ? $user->id : null]);
        $this->assertTrue($user->is(User::currentUser()));

        return $user;
    }

    public static function otherUsers(): array
    {
        return ['in the session' => [true], 'without a session, as in a queue worker' => [false]];
    }

    #[DataProvider('otherUsers')]
    public function test_the_setting_of_the_admin_counts_for_another_user(bool $inSession): void
    {
        $this->skipTlsVerification();
        $this->skipTlsVerification($this->otherUser($inSession), '0');

        $this->assertVerified(false, 'https://heimdall.local/');
    }

    #[DataProvider('otherUsers')]
    public function test_the_setting_of_another_user_does_not_count(bool $inSession): void
    {
        $this->skipTlsVerification($this->otherUser($inSession));

        $this->assertVerified(true, 'https://heimdall.local/');

        $this->skipTlsVerification(value: '0');

        $this->assertVerified(true, 'https://heimdall.local/');
    }

    public function test_a_self_hosted_source_is_verified_while_there_is_no_admin(): void
    {
        $this->skipTlsVerification($this->otherUser(true));
        User::whereKey(1)->delete();

        $this->assertVerified(true, 'https://heimdall.local/');
    }

    public function test_a_self_hosted_source_is_verified_while_there_is_no_settings_table(): void
    {
        Schema::drop('settings');

        $this->assertVerified(true, 'https://heimdall.local/');
    }
}

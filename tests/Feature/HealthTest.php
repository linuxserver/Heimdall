<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustProxies;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * GET /health answers any monitor. How many items and users there are is for
 * those who may see them.
 */
class HealthTest extends TestCase
{
    use InteractsWithRoles;
    use RefreshDatabase;

    private const LIMIT = 30;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->addItemForRole('Plex', 'media');
    }

    private function health(string $address = '192.0.2.1', array $headers = []): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address])->get('/health', $headers);
    }

    private function protectUser(): User
    {
        $user = User::find(1);
        $user->forceFill(['password' => bcrypt('secret')])->save();

        return $user;
    }

    public function test_an_open_install_shows_the_counts(): void
    {
        $this->health()->assertOk()->assertExactJson(['status' => 'ok', 'items' => 1, 'users' => 1]);
    }

    public function test_a_visitor_who_has_to_log_in_gets_the_status_only(): void
    {
        $this->protectUser();

        $this->health()->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_a_public_dashboard_does_not_open_the_counts(): void
    {
        $this->protectUser()->forceFill(['public_front' => 1])->save();

        $this->health()->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_a_logged_in_user_gets_the_counts(): void
    {
        $this->actingAs($this->protectUser());

        $this->health()->assertOk()->assertExactJson(['status' => 'ok', 'items' => 1, 'users' => 1]);
    }

    public static function rolesWithoutCounts(): array
    {
        return [
            'no roles header' => [null],
            'another role' => ['media'],
        ];
    }

    #[DataProvider('rolesWithoutCounts')]
    public function test_roles_mode_gives_other_roles_the_status_only(?string $roles): void
    {
        $this->enableRolesMode();

        $this->health(headers: $this->rolesHeaders($roles))->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_roles_mode_gives_the_admin_role_the_counts(): void
    {
        $this->enableRolesMode();

        $this->health(headers: $this->rolesHeaders('admin'))->assertOk()
            ->assertExactJson(['status' => 'ok', 'items' => 1, 'users' => 1]);
    }

    public function test_one_address_cannot_use_up_the_checks_of_another(): void
    {
        for ($i = 0; $i < self::LIMIT; $i++) {
            $this->health()->assertOk();
        }

        $this->health()->assertStatus(429);
        $this->health('192.0.2.2')->assertOk()->assertJson(['status' => 'ok']);
    }

    /**
     * The file cache keeps every counter, and a client can name any address.
     */
    public function test_naming_ever_more_addresses_does_not_add_ever_more_counters(): void
    {
        TrustProxies::at('172.17.0.1');

        for ($i = 0; $i < 300; $i++) {
            $this->health('172.17.0.1', ['X-Forwarded-For' => '198.51.'.intdiv($i, 250).'.'.$i % 250])->assertOk();
        }

        $counters = preg_grep('/^health\|.*(?<!:timer)$/', array_keys(Cache::getStore()->all()));
        $this->assertNotEmpty($counters);
        $this->assertLessThanOrEqual(256, count($counters));
    }
}

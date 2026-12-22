<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Roles mode with the roles header absent.
 *
 * The header is supplied by the reverse proxy, so it is missing whenever
 * something reaches Heimdall without going through it: a healthcheck on the
 * container port, a probe on the published port, a proxy that has not been
 * configured yet, or a request the proxy passes through unauthenticated.
 * None of those should take the dashboard down.
 */
class RolesHeaderMissingTest extends TestCase
{
    use InteractsWithRoles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableRolesMode();
    }

    public function test_dash_still_renders_when_the_roles_header_is_absent(): void
    {
        $this->seed();

        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_a_request_without_the_roles_header_gets_no_admin_controls(): void
    {
        $this->seed();

        $response = $this->get('/');

        $response->assertStatus(200);
        // Degrading has to fail closed. An absent header is no roles at all,
        // never the admin role.
        $response->assertDontSee('id="config-buttons"', false);
    }

    public function test_a_request_without_the_roles_header_gets_no_dashboard_tiles(): void
    {
        $this->seed();

        $this->addItemForRole('Unifi Controller', 'admin');

        $response = $this->get('/');

        $response->assertStatus(200);
        // No roles means no tiles, rather than an error page or every tile.
        $response->assertDontSee('data-name="Unifi Controller"', false);
    }

    public function test_the_admin_role_is_still_honoured_when_the_header_is_present(): void
    {
        $this->seed();

        $response = $this->get('/', $this->rolesHeaders('admin'));

        $response->assertStatus(200);
        $response->assertSee('id="config-buttons"', false);
    }
}

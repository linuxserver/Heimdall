<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustProxies;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Each user gets ten website lookups a minute, wherever they come from.
 */
class WebsiteLookupThrottleTest extends TestCase
{
    use RefreshDatabase;

    private const LIMIT = 10;

    protected function setUp(): void
    {
        parent::setUp();

        // The client then has the address it names in X-Forwarded-For
        TrustProxies::at('172.17.0.1');

        $this->seed();
    }

    /**
     * An address that cannot be looked up: past the throttle it answers 400
     * without sending anything.
     */
    private function lookup(int $client): int
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '172.17.0.1'])
            ->get('/items/websitelookup/***', ['X-Forwarded-For' => '198.51.100.'.$client])
            ->getStatusCode();
    }

    public function test_the_limit_holds_for_every_address_a_user_comes_from(): void
    {
        for ($i = 1; $i <= self::LIMIT; $i++) {
            $this->assertSame(400, $this->lookup($i));
        }

        $this->assertSame(429, $this->lookup(self::LIMIT + 1));
    }

    public function test_another_user_has_a_limit_of_their_own(): void
    {
        for ($i = 0; $i < self::LIMIT; $i++) {
            $this->lookup(1);
        }
        $this->assertSame(429, $this->lookup(1));

        $this->withSession(['current_user_id' => User::factory()->create(['password' => null])->id]);

        $this->assertSame(400, $this->lookup(1));
    }
}

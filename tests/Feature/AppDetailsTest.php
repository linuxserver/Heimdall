<?php

namespace Tests\Feature;

use App\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The single/{appid} route: the details of one app from the apps list.
 */
class AppDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_details_are_sent_as_json(): void
    {
        $app = Application::apps()->first();

        $response = $this->get('/single/'.$app->appid);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/json');
        $response->assertJson(['appid' => $app->appid, 'name' => $app->name]);
    }

    public function test_the_details_of_an_unknown_app_are_null(): void
    {
        $response = $this->get('/single/unknown');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/json');
        $this->assertSame('null', $response->getContent());
    }
}

<?php

namespace Tests\Feature;

use Database\Seeders\UsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UsersSeeder::class);
    }

    public function test_import_page_loads_successfully(): void
    {
        $response = $this->get(route('items.import'));

        $response->assertStatus(200);
        $response->assertSee('Import');
    }
}
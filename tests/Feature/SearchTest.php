<?php

namespace Tests\Feature;

use App\Item;
use App\SearchInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InstallsAppClasses;
use Tests\TestCase;

/** An app that can be searched, which sends the visitor on to its own search. */
class SearchableApp implements SearchInterface
{
    public string $type = 'external';

    public function getResults($query, $providerdetails)
    {
        return redirect($providerdetails->url.'?q='.$query);
    }
}

class SearchTest extends TestCase
{
    use InstallsAppClasses;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_search_page_redirects_correctly(): void
    {
        $provider = 'google'; // Example provider
        $query = 'test'; // Example search term

        $response = $this->get(route('search', ['provider' => $provider, 'q' => $query]));

        $response->assertStatus(302);

        $expectedUrl = 'https://www.google.com/search?q=' . urlencode($query);
        $response->assertRedirect($expectedUrl);
    }

    public function test_search_page_with_invalid_provider(): void
    {
        $provider = 'invalid_provider'; // Invalid provider
        $query = 'test'; // Example search term

        $response = $this->get(route('search', ['provider' => $provider, 'q' => $query]));

        $response->assertStatus(404); // Assert that the response status is 404
    }

    public function test_searching_an_app_leads_to_its_address(): void
    {
        $this->seed();
        $class = $this->installAppClass(SearchableApp::class, 'SearchableTestApp');
        $app = Item::factory()->create(['url' => 'https://app.example', 'class' => $class]);

        $this->get(route('search', ['provider' => $app->id]))->assertRedirect('https://app.example');
        $this->get(route('search', ['provider' => $app->id, 'q' => 'a']))->assertRedirect('https://app.example?q=a');
    }

    public function test_an_app_with_a_script_address_cannot_be_searched(): void
    {
        $this->seed();
        $class = $this->installAppClass(SearchableApp::class, 'SearchableTestApp');
        // With the slashes it is a full address, which redirect() passes on as it is
        $app = Item::factory()->create(['url' => 'javascript://a/%0aalert(1)', 'class' => $class]);

        $this->get(route('search', ['provider' => $app->id]))->assertNotFound();
        $this->get(route('search', ['provider' => $app->id, 'q' => 'a']))->assertNotFound();
    }
}

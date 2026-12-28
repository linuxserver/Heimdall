<?php

namespace Tests\Feature;

use App\Helpers\AppSource;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\FakesAppSource;
use Tests\TestCase;

/**
 * How often the app source is asked for.
 */
class AppSourceTest extends TestCase
{
    use FakesAppSource;
    use RefreshDatabase;

    public function test_an_unreachable_source_is_not_asked_for_the_next_file(): void
    {
        $mock = $this->answerWith(
            new ConnectException('Unreachable', new Request('GET', 'files/a.zip')),
            new Response(200, [], 'b')
        );

        $this->assertNull(app(AppSource::class)->get('files/a.zip'));
        $this->assertNull(app(AppSource::class)->get('files/b.zip'));

        $this->assertSame(1, $mock->count());
    }

    public function test_a_source_without_one_file_is_asked_for_the_next(): void
    {
        $this->answerWith(new Response(404), new Response(200, [], 'b'));

        $this->assertNull(app(AppSource::class)->get('files/a.zip'));
        $this->assertSame('b', app(AppSource::class)->get('files/b.zip'));
    }

    public function test_an_unreachable_source_is_asked_again_by_the_next_request_or_job(): void
    {
        $source = app(AppSource::class);
        $this->assertSame($source, app(AppSource::class));

        $this->app->forgetScopedInstances();

        $this->assertNotSame($source, app(AppSource::class));
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageScriptsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    /**
     * The scripts a page loads from files, in order, as [path, whether it is a
     * module].
     */
    private function scriptsOf(string $page): array
    {
        $html = $this->get($page)->assertOk()->getContent();
        preg_match_all('~<script([^>]*)\bsrc="[^"]*?/((?:build|js)/[^"]+)"([^>]*)>~', $html, $scripts, PREG_SET_ORDER);

        return array_map(
            fn (array $script) => [$script[2], str_contains($script[1].$script[3], 'module')],
            $scripts
        );
    }

    private function built(string $source): string
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);

        return 'build/'.$manifest[$source]['file'];
    }

    /**
     * Inline scripts, custom JavaScript and the config views of apps use $
     * before the bundle, a module, has run. So the libraries are plain scripts.
     */
    public function test_the_item_form_loads_jquery_then_select2_as_plain_scripts(): void
    {
        $this->assertSame([
            ['js/fontawesome.js', false],
            [$this->built('node_modules/jquery/dist/jquery.min.js'), false],
            [$this->built('resources/assets/js/index.js'), true],
            [$this->built('node_modules/select2/dist/js/select2.min.js'), false],
        ], $this->scriptsOf('/items/create'));
    }

    public function test_the_user_list_loads_jquery_as_a_plain_script(): void
    {
        $this->assertSame([
            [$this->built('node_modules/jquery/dist/jquery.min.js'), false],
            [$this->built('resources/assets/js/index.js'), true],
        ], $this->scriptsOf('/userselect'));
    }
}

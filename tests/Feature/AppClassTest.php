<?php

namespace Tests\Feature;

use App\EnhancedApps;
use App\Item;
use App\SearchInterface;
use Tests\Feature\Concerns\InstallsAppClasses;
use Tests\TestCase;

/** Counts how often any of the fixtures below is created. */
abstract class AppClassFixture
{
    public static int $created = 0;

    public function __construct()
    {
        self::$created++;
    }
}

class AppClassEnhanced extends AppClassFixture implements EnhancedApps
{
    public function test()
    {
    }

    public function livestats()
    {
    }

    public function url($endpoint)
    {
    }
}

class AppClassSearch extends AppClassFixture implements SearchInterface
{
    public $type = 'external';

    public function getResults($query, $providerdetails)
    {
    }
}

class AppClassPlain extends AppClassFixture
{
}

/**
 * Which of the classes an item can hold are used as an app.
 */
class AppClassTest extends TestCase
{
    use InstallsAppClasses;

    protected function setUp(): void
    {
        parent::setUp();

        AppClassFixture::$created = 0;
    }

    public function test_an_enhanced_app_is_recognised_without_creating_it(): void
    {
        $this->assertTrue(Item::isEnhanced($this->installAppClass(AppClassEnhanced::class, 'AppClassEnhanced')));

        foreach ([
            $this->installAppClass(AppClassPlain::class, 'AppClassPlain'),
            $this->installAppClass(AppClassSearch::class, 'AppClassSearch'),
            AppClassEnhanced::class,
            'App\SupportedApps\AppClassMissing\AppClassMissing',
            'null',
            '',
            null,
            ['App\SupportedApps\AppClassEnhanced\AppClassEnhanced'],
        ] as $class) {
            $this->assertFalse(Item::isEnhanced($class), json_encode($class));
        }

        $this->assertSame(0, AppClassFixture::$created);
    }

    public function test_only_a_search_app_is_created_as_a_search_provider(): void
    {
        foreach ([
            $this->installAppClass(AppClassPlain::class, 'AppClassPlain'),
            $this->installAppClass(AppClassEnhanced::class, 'AppClassEnhanced'),
            AppClassSearch::class,
            'App\SupportedApps\AppClassMissing\AppClassMissing',
            'null',
            null,
        ] as $class) {
            $this->assertFalse(Item::isSearchProvider($class), json_encode($class));
        }
        $this->assertSame(0, AppClassFixture::$created);

        $provider = Item::isSearchProvider($this->installAppClass(AppClassSearch::class, 'AppClassSearch'));

        $this->assertInstanceOf(AppClassSearch::class, $provider);
        $this->assertSame(1, AppClassFixture::$created);
    }
}

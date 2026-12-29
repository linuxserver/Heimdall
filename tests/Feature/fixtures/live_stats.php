<?php

/**
 * Answers with the live stats of an app whose livestats() is the PHP code in
 * the environment variable LIVE_STATS_CODE. For what can only be tested in a
 * process of its own. It starts Laravel up to registering its services,
 * which needs no database.
 */

namespace App\SupportedApps\GetStatsProcessApp;

require __DIR__.'/../../../vendor/autoload.php';

class GetStatsProcessApp extends \App\SupportedApps
{
    public $config;

    public function livestats()
    {
        return eval(getenv('LIVE_STATS_CODE'));
    }
}

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->instance('request', \Illuminate\Http\Request::create('/get_stats/1'));
$app->bootstrapWith([
    \Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables::class,
    \Illuminate\Foundation\Bootstrap\LoadConfiguration::class,
    \Illuminate\Foundation\Bootstrap\HandleExceptions::class,
    \Illuminate\Foundation\Bootstrap\RegisterFacades::class,
    \Illuminate\Foundation\Bootstrap\RegisterProviders::class,
]);

$controller = new \App\Http\Controllers\ItemController;
$answer = (new \ReflectionMethod($controller, 'liveStats'))
    ->invoke($controller, new \App\Item(['class' => GetStatsProcessApp::class]));
(new \ReflectionMethod($controller, 'statsResponse'))->invoke($controller, $answer)->send();

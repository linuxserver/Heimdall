<?php

namespace Tests\Feature\Concerns;

use App\Helpers\AppSource;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

trait FakesAppSource
{
    /**
     * The app source gives these answers, in this order. What was not asked for
     * is what the returned handler still counts.
     */
    private function answerWith(Response|ConnectException ...$answers): MockHandler
    {
        $mock = new MockHandler($answers);
        $this->app->instance(AppSource::class, new AppSource(HandlerStack::create($mock)));

        return $mock;
    }
}

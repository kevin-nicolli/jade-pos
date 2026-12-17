<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\InMemorySessionHandler;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->make('session')->extend('array', function ($app) {
            return new InMemorySessionHandler($app['config']->get('session.lifetime'));
        });
    }
}

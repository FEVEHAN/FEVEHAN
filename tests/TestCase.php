<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** The demo catalogue the tests are written against, whatever the shop sells today. */
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $app['config']->set('shop.seed.catalog', base_path('tests/fixtures/seed/catalog.json'));
        $app['config']->set('shop.seed.content', base_path('tests/fixtures/seed/content.json'));

        return $app;
    }
}

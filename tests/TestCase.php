<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * Audit finding T1: RefreshDatabase drops and re-migrates whatever database
     * the app is configured for. phpunit.xml now points at sqlite :memory:, but an
     * exported DB_DATABASE or a stale `php artisan config:cache` can still route
     * tests to a real database. Refuse to run (before any trait touches the DB)
     * unless the target is clearly a throw-away test database.
     */
    protected function setUpTraits()
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        $isSafe = $database === ':memory:' || str_contains(strtolower(basename($database)), 'test');

        if (! $isSafe) {
            $this->fail("Refusing to run tests against non-test database [{$connection}: {$database}]. "
                .'Use sqlite :memory: (phpunit.xml) or a database whose name contains "test"; '
                .'run `php artisan config:clear` if the config is cached.');
        }

        return parent::setUpTraits();
    }
}

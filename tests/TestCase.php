<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Runs before any testing trait (RefreshDatabase etc.) touches the
     * database: tests may only ever use the throw-away in-memory SQLite
     * database configured in phpunit.xml, never a real shop database.
     */
    protected function setUpTraits()
    {
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "Tests refused to run against the [{$connection}] database \"{$database}\". "
                . 'They only run on in-memory SQLite (see phpunit.xml). '
                . 'If the config is cached, run: php artisan config:clear'
            );
        }

        return parent::setUpTraits();
    }
}

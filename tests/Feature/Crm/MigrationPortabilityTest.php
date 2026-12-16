<?php

namespace Tests\Feature\Crm;

use Tests\TestCase;

/**
 * The migrations have to run on the servers the shop is actually hosted
 * on: MySQL 8, but also MariaDB and MySQL 5.7 (cPanel, Laragon, XAMPP),
 * where `explicit_defaults_for_timestamp` is off.
 *
 * On those servers the first TIMESTAMP NOT NULL column of a table gets an
 * implicit "update on every write" default and every further one gets a
 * zero default, which strict mode refuses:
 *
 *   SQLSTATE[42000]: Invalid default value for 'deadline_at'
 *
 * The migration then stops half-way and the panel is left with missing
 * tables. A nullable timestamp (what Laravel's own timestamps() uses) is
 * created the same way everywhere.
 */
class MigrationPortabilityTest extends TestCase
{
    public function test_no_migration_declares_a_timestamp_column_that_needs_an_implicit_default(): void
    {
        $offenders = [];

        foreach (glob(database_path('migrations/*.php')) as $file) {
            foreach (file($file) as $number => $line) {
                if (! preg_match("/->timestamp\('([^']+)'\)/", $line, $match)) {
                    continue;
                }

                if (str_contains($line, 'nullable()') || str_contains($line, 'useCurrent')) {
                    continue;
                }

                $offenders[] = basename($file) . ':' . ($number + 1) . ' — ' . $match[1];
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "Bu sütunlar MariaDB/MySQL 5.7-də miqrasiyanı dayandıra bilər; ->nullable() əlavə edin:\n" . implode("\n", $offenders)
        );
    }
}

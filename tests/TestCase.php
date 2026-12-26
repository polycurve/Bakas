<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to run any test unless the configured SQL Server database is
     * exactly the disposable test database 'bakas_test'. This guard runs while
     * the application is created, i.e. before any test trait (DatabaseMigrations
     * / migrate:fresh) can touch the database.
     */
    public static function assertSafeTestDatabaseName(?string $databaseName): void
    {
        if ($databaseName !== 'bakas_test') {
            throw new RuntimeException(
                "Refusing to run tests: the SQL Server test database must be exactly 'bakas_test' (got '"
                .($databaseName ?? 'null')."'). Check phpunit.xml and .env.testing before any migrate:fresh."
            );
        }
    }

    /**
     * Shared active session payload for authenticated test requests
     * (session.policy requires start time, last activity and matching epoch).
     *
     * @return array<string, int>
     */
    protected function activeSession(): array
    {
        return [
            'auth.started_at' => time() - 60,
            'auth.last_activity_at' => time() - 10,
            'auth.session_epoch' => 0,
        ];
    }

    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = (string) $app['config']->get('database.default', 'sqlsrv');
        $database = $app['config']->get("database.connections.{$connection}.database");

        self::assertSafeTestDatabaseName(is_string($database) ? $database : null);

        return $app;
    }
}

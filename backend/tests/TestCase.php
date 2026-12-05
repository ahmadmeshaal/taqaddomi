<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        if (! $app->environment('testing') || $app->configurationIsCached()) {
            throw new RuntimeException('Tests require an uncached testing application.');
        }

        $port = getenv('TAQADDOMI_TEST_MARIADB_PORT');
        if ($port !== false) {
            if (! filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]])
                || $port === '3306') {
                throw new RuntimeException('Use a dedicated local MariaDB test instance on a separate port.');
            }
            $connection = [
                'driver' => 'mariadb',
                'host' => '127.0.0.1',
                'port' => $port,
                'database' => 'taqaddomi_testing',
                'username' => getenv('TAQADDOMI_TEST_MARIADB_USER') ?: 'root',
                'password' => getenv('TAQADDOMI_TEST_MARIADB_PASSWORD') ?: '',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
            ];
        } else {
            $database = storage_path('testing.sqlite');
            if (! is_file($database) && ! touch($database)) {
                throw new RuntimeException('Unable to create the SQLite test database.');
            }
            $connection = [
                'driver' => 'sqlite',
                'database' => $database,
                'prefix' => '',
                'foreign_key_constraints' => true,
                'busy_timeout' => 5000,
                'journal_mode' => 'WAL',
            ];
        }

        $app['config']->set([
            'database.default' => 'tests',
            'database.connections.tests' => $connection,
            'session.connection' => 'tests',
            'cache.stores.database.connection' => 'tests',
            'cache.stores.database.lock_connection' => 'tests',
        ]);

        return $app;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature\Concerns;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabaseState;

/**
 * Migrates once per process but deliberately does NOT wrap each test in an
 * outer transaction. RefreshDatabase's transaction would swallow every
 * DB::afterCommit callback — including the exact enqueue path this suite
 * verifies — so tests here commit for real and clean up explicitly.
 *
 * The migrated in-memory PDO is re-attached between tests (same as stock
 * RefreshDatabase) so each app boot keeps the schema and the committed rows
 * this suite intentionally persists until tearDown.
 */
trait RunsUntransactedDatabase
{
    public function refreshDatabase(): void
    {
        $connection = $this->app->make('db')->connection();
        if (! $this->app->environment('testing') || $connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Webhook acceptance requires an isolated in-memory SQLite database.');
        }
        $this->beforeRefreshingDatabase();
        $this->restoreInMemoryDatabase();

        $database = $this->app->make('db');
        $restored = false;
        foreach ($this->connectionsToTransact() as $name) {
            if (isset(RefreshDatabaseState::$inMemoryConnections[$name])) {
                $database->connection($name)->setPdo(RefreshDatabaseState::$inMemoryConnections[$name]);
                $restored = true;
            }
        }

        if (! $restored && ! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh', $this->migrateFreshUsing());
            $this->app[Kernel::class]->setArtisan(null);

            foreach ($this->connectionsToTransact() as $name) {
                if ($this->usingInMemoryDatabase($name)) {
                    RefreshDatabaseState::$inMemoryConnections[$name] = $database->connection($name)->getPdo();
                }
            }

            $this->updateLocalCacheOfInMemoryDatabases();
            RefreshDatabaseState::$migrated = true;
        }

        $this->afterRefreshingDatabase();
    }

    public function beginDatabaseTransaction(): void {}
}

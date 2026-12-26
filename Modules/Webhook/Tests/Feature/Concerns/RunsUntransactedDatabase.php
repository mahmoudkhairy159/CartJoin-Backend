<?php

declare(strict_types=1);

namespace Modules\Webhook\Tests\Feature\Concerns;

use Illuminate\Contracts\Console\Kernel;
use PDO;
use PHPUnit\Framework\Attributes\AfterClass;

/**
 * Webhook acceptance requires real commits for DB::afterCommit callbacks.
 * Keep the migrated database private to each test class. Publishing it in
 * RefreshDatabaseState would expose committed notifications to other suites.
 */
trait RunsUntransactedDatabase
{
    private static ?PDO $webhookDatabase = null;

    public function refreshDatabase(): void
    {
        $connection = $this->app->make('db')->connection();
        if (! $this->app->environment('testing') || $connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Webhook acceptance requires an isolated in-memory SQLite database.');
        }
        $this->beforeRefreshingDatabase();

        if (self::$webhookDatabase === null) {
            $this->migrateDatabases();
            $this->app[Kernel::class]->setArtisan(null);
            self::$webhookDatabase = $this->app->make('db')->connection()->getPdo();
        } else {
            $connection->setPdo(self::$webhookDatabase);
        }

        $this->afterRefreshingDatabase();
    }

    #[AfterClass]
    public static function releaseWebhookDatabase(): void
    {
        self::$webhookDatabase = null;
    }
}

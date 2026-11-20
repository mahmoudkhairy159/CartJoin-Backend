<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        $this->registerSqliteCompatibilityFunctions();
    }

    /**
     * MySQL scalar functions the services rely on (`GREATEST(x, 0)` floors
     * in Inventory/Loyalty) that SQLite — the test-suite driver — lacks.
     * Registered on every new SQLite connection so `:memory:` databases
     * created per test pick them up too.
     */
    protected function registerSqliteCompatibilityFunctions(): void
    {
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event): void {
            $connection = $event->connection;

            if ($connection->getDriverName() !== 'sqlite') {
                return;
            }

            $pdo = $connection->getPdo();

            $pdo->sqliteCreateFunction('GREATEST', static fn (mixed ...$values): mixed => max($values));
            $pdo->sqliteCreateFunction('LEAST', static fn (mixed ...$values): mixed => min($values));
        });
    }
}

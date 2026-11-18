<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Foundation\Application;

trait CreatesApplication
{
    /**
     * Creates the application booted for tests.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        // Register the modular factory resolver before any test code runs.
        // Laravel's default resolver produces Database\Factories\Models\…
        // for any non-app model, which breaks every module factory.
        Factory::guessFactoryNamesUsing(function (string $modelName): string {
            if (preg_match('#^Modules\\\\([^\\\\]+)\\\\App\\\\Models\\\\(.+)$#', $modelName, $m)) {
                $module = $m[1];
                $model = str_replace('\\', '', $m[2]);

                return "Modules\\{$module}\\Database\\Factories\\{$model}Factory";
            }

            $model = class_basename($modelName);

            return "Database\\Factories\\{$model}Factory";
        });

        return $app;
    }
}

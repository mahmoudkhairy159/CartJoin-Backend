<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class MigrateFreshOrderedModules extends Command
{
    protected $signature = 'module:migrate-fresh-ordered {--seed}';

    protected $description = 'Run module:migrate-fresh for all modules in configured order';

    public function handle()
    {
        $moduleOrder = config('modules.paths.module_order', []);

        if (empty($moduleOrder)) {
            $this->error('No module order defined in config/modules.php as "module_order"');

            return 1;
        }
        // Drop all tables before running module migrations
        $this->info('Dropping all tables...');
        Artisan::call('db:wipe', [
            '--force' => true,
        ]);
        $this->info(Artisan::output());
        foreach ($moduleOrder as $moduleName) {
            $this->info("Migrating fresh module: {$moduleName}");

            $params = ['module' => $moduleName];
            if ($this->option('seed')) {
                $params['--seed'] = true;
            }

            $exitCode = Artisan::call('module:migrate', $params);

            $this->info(Artisan::output());

            if ($exitCode !== 0) {
                $this->error("Failed to migrate fresh module: {$moduleName}");

                return $exitCode;
            }
        }

        $this->info('All modules migrated fresh in order.');

        return 0;
    }
}

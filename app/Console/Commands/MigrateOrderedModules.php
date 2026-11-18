<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class MigrateOrderedModules extends Command
{
    protected $signature = 'module:migrate-ordered {--seed}';

    protected $description = 'Run module:migrate for all modules in configured order';

    public function handle()
    {
        $moduleOrder = config('modules.paths.module_order', []);

        if (empty($moduleOrder)) {
            $this->error('No module order defined in config/modules.php as "module_order"');

            return 1;
        }

        foreach ($moduleOrder as $moduleName) {
            $this->info("Migrating module: {$moduleName}");

            $params = ['module' => $moduleName];
            if ($this->option('seed')) {
                $params['--seed'] = true;
            }

            $exitCode = Artisan::call('module:migrate', $params);

            $this->info(Artisan::output());

            if ($exitCode !== 0) {
                $this->error("Failed to migrate module: {$moduleName}");

                return $exitCode;
            }
        }

        $this->info('All modules migrated in order.');

        return 0;
    }
}

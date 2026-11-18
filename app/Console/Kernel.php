<?php

declare(strict_types=1);

namespace App\Console;

use App\Console\Commands\MigrateFreshOrderedModules;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [
        MigrateFreshOrderedModules::class,
    ];
}

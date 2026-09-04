<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders\Concerns;

/**
 * Prints a consistent statistics block at the end of a seeder run.
 *
 * @phpstan-type StatValue int|string|float
 */
trait ReportsSeederStatistics
{
    /**
     * @param  array<string, StatValue>  $stats  Human-readable label => value
     */
    protected function seedStatistics(string $seederTitle, array $stats): void
    {
        if (! isset($this->command) || $this->command === null) {
            return;
        }

        $this->command->newLine();
        $this->command->info("=== {$seederTitle} — statistics ===");
        foreach ($stats as $label => $value) {
            $this->command->line("  • {$label}: {$value}");
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenancy;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class HeldWorkSummaryCommand extends Command
{
    protected $signature = 'tenancy:held-work-summary {--tenant=}';

    protected $description = 'Show held and quarantined background-work volume and age by tenant';

    public function handle(): int
    {
        $query = DB::table('held_background_work')
            ->selectRaw('tenant_id, status, COUNT(*) as volume, MIN(held_at) as oldest_held_at')
            ->groupBy('tenant_id', 'status')
            ->orderBy('tenant_id');

        if ($this->option('tenant') !== null) {
            $query->where('tenant_id', (int) $this->option('tenant'));
        }

        $this->table(['Tenant', 'Status', 'Volume', 'Oldest held'], $query->get()->map(fn (object $row): array => [
            $row->tenant_id,
            match ((int) $row->status) {
                1 => 'held', 2 => 'completed', 3 => 'quarantined', 4 => 'requeued', default => 'unknown'
            },
            $row->volume,
            $row->oldest_held_at,
        ])->all());

        return self::SUCCESS;
    }
}

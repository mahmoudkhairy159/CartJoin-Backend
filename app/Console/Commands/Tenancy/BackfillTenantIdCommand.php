<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenancy;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

final class BackfillTenantIdCommand extends Command
{
    protected $signature = 'tenancy:backfill-tenant-id
        {target : order-gift-card-redemptions or loyalty-tiers}
        {--dry-run : Preview only (the default unless --apply is supplied)}
        {--apply : Persist the backfill}
        {--report= : Report path; defaults under storage/app/tenancy-backfills}
        {--chunk=500 : Rows processed per batch}
        {--after=0 : Resume after this primary key}';

    protected $description = 'Preview or apply resumable, non-deleting tenant_id backfills';

    public function handle(): int
    {
        $target = (string) $this->argument('target');
        $apply = (bool) $this->option('apply');
        $mapping = $this->mapping($target);
        // Intentionally platform-wide: this operator-only reconciliation must
        // compare the entire target before and after a tenant-id repair.
        $beforeTotal = DB::table($mapping['table'])->count();
        $beforeMissing = DB::table($mapping['table'])->whereNull('tenant_id')->count();
        $processed = 0;
        $unresolved = [];
        $checksum = hash_init('sha256');

        DB::table($mapping['table'])
            ->where('id', '>', max(0, (int) $this->option('after')))
            ->whereNull('tenant_id')
            ->orderBy('id')
            ->chunkById(max(1, (int) $this->option('chunk')), function ($rows) use ($mapping, $apply, &$processed, &$unresolved, $checksum): void {
                foreach ($rows as $row) {
                    $tenantId = DB::table($mapping['parent_table'])
                        ->where('id', $row->{$mapping['parent_key']})
                        ->value('tenant_id');
                    hash_update($checksum, $row->id.':'.($tenantId ?? 'null').';');
                    $processed++;

                    if ($tenantId === null) {
                        $unresolved[] = (int) $row->id;

                        continue;
                    }

                    if ($apply) {
                        DB::table($mapping['table'])->where('id', $row->id)->update(['tenant_id' => $tenantId]);
                    }
                }
            }, 'id');

        $report = [
            'target' => $target,
            'mode' => $apply ? 'apply' : 'dry-run',
            'before_total' => $beforeTotal,
            'before_missing_tenant_id' => $beforeMissing,
            'processed' => $processed,
            'unresolved_ids' => $unresolved,
            'after_total' => DB::table($mapping['table'])->count(),
            'after_missing_tenant_id' => DB::table($mapping['table'])->whereNull('tenant_id')->count(),
            'checksum' => hash_final($checksum),
            'deletions' => 0,
            'generated_at' => now()->toIso8601String(),
        ];

        $path = $this->reportPath($target);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
        $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $unresolved === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{table: string, parent_table: string, parent_key: string} */
    private function mapping(string $target): array
    {
        return match ($target) {
            'order-gift-card-redemptions' => ['table' => 'order_gift_card_redemptions', 'parent_table' => 'orders', 'parent_key' => 'order_id'],
            'loyalty-tiers' => ['table' => 'loyalty_tiers', 'parent_table' => 'loyalty_programs', 'parent_key' => 'loyalty_program_id'],
            default => throw new RuntimeException("Unsupported tenancy backfill target: {$target}"),
        };
    }

    private function reportPath(string $target): string
    {
        $requested = $this->option('report');

        return is_string($requested) && $requested !== ''
            ? base_path($requested)
            : rtrim((string) config('tenancy.backfill_reports.path'), DIRECTORY_SEPARATOR)
                .DIRECTORY_SEPARATOR.$target.'-'.now()->format('Ymd-His').'.json';
    }
}

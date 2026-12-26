<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use App\Support\ApiPagination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Enums\WalletReviewRunStatus as RunStatus;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Jobs\ProcessWalletReviewRun;
use Modules\Wallet\App\Repositories\WalletReviewRunRepository;
use Modules\Wallet\App\Repositories\WalletSourceOwnershipRepository;

final class WalletReviewRuns
{
    public function __construct(private readonly WalletReviewRunRepository $repository, private readonly WalletSourceOwnershipRepository $ownership) {}

    public function listing(?int $tenant, int $number = 1): array
    {
        $page = $this->repository->runs($tenant)->latest('id')->paginate(25, ['*'], 'page', $number);

        return ['items' => $page->items(), 'pagination' => ApiPagination::metadata($page)];
    }

    public function requireRun(?int $tenant, string $publicId): object
    {
        return $this->repository->runs($tenant)->where('public_id', $publicId)->first() ?? throw new WalletNotFoundException;
    }

    public function show(?int $tenant, string $publicId, int $page = 1): array
    {
        $run = $this->requireRun($tenant, $publicId);
        $findings = $this->repository->findings($run);
        $run->finding_count = (clone $findings)->count();
        $run->findings = $findings->forPage(max(1, $page), 50)->get();

        return ['run' => $run];
    }

    public function start(int $tenant, string $key, bool $scheduled = false): array
    {
        return DB::transaction(function () use ($tenant, $key, $scheduled) {
            DB::table('tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
            $run = $this->repository->runs($tenant)->where('request_key', $key)->first();
            if (! $run) {
                if (! $scheduled && ! Str::isUuid($key)) {
                    throw new WalletNotFoundException;
                }
                $id = (string) Str::uuid();
                $this->repository->runs($tenant)->insert([
                    'public_id' => $id, 'tenant_id' => $tenant, 'request_key' => $key,
                    'source_limits' => json_encode($this->ownership->limits($tenant), JSON_THROW_ON_ERROR),
                    'last_order_id' => (int) DB::table('orders')->where('tenant_id', $tenant)->max('id'),
                    'last_account_id' => DB::table('wallet_accounts')->where('tenant_id', $tenant)->max('id') ?? 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                $id = $run->public_id;
                if ((int) $run->status === RunStatus::FAILED->value) {
                    $this->repository->runs($tenant)->where('id', $run->id)->update(['status' => RunStatus::QUEUED->value, 'updated_at' => now()]);
                }
            }
            if (! $run || (int) $run->status !== RunStatus::COMPLETED->value) {
                ProcessWalletReviewRun::dispatch($tenant, $id)->afterCommit();
            }

            return $this->show($tenant, $id);
        }, 3);
    }

    public function step(int $tenant, string $id, WalletReconciliationService $reconciliation): bool
    {
        return DB::transaction(function () use ($tenant, $id, $reconciliation) {
            $query = $this->repository->runs($tenant)->where('public_id', $id);
            $run = (clone $query)->lockForUpdate()->first();
            if (! $run || ! in_array((int) $run->status, [RunStatus::QUEUED->value, RunStatus::RUNNING->value], true)) {
                return false;
            }
            $account = DB::table('wallet_accounts')->where('tenant_id', $tenant)->where('id', '>', $run->cursor)
                ->where('id', '<=', $run->last_account_id)->orderBy('id')->lockForUpdate()->value('id');
            if ($account === null) {
                $lastOrder = $run->last_order_id ?? (int) DB::table('orders')->where('tenant_id', $tenant)->max('id');
                $orphans = $reconciliation->checkUnownedSources($tenant, (int) $run->source_cursor, (int) $lastOrder);
                if ($orphans !== []) {
                    $this->recordFindings($tenant, (int) $run->id, array_values($orphans));
                    $query->update(['status' => RunStatus::RUNNING->value, 'source_cursor' => array_key_last($orphans), 'last_order_id' => $lastOrder,
                        'unowned_sources' => $run->unowned_sources + count($orphans), 'updated_at' => now()]);

                    return true;
                }
                $limits = $run->source_limits ? json_decode($run->source_limits, true, flags: JSON_THROW_ON_ERROR) : $this->ownership->limits($tenant);
                foreach (WalletSourceOwnershipRepository::TABLES as $index => $table) {
                    if ($index < $run->ownership_source_index) {
                        continue;
                    }
                    $cursor = $index === (int) $run->ownership_source_index ? (int) $run->ownership_cursor : 0;
                    $missing = $this->ownership->missing($table, $tenant, $cursor, (int) ($limits[$table] ?? 0));
                    if ($missing === []) {
                        continue;
                    }
                    $keys = array_map(fn ($row) => $reconciliation->recordMissingOwner($tenant, $table, (int) $row), $missing);
                    $this->recordFindings($tenant, (int) $run->id, $keys);
                    $query->update(['status' => RunStatus::RUNNING->value, 'source_cursor' => $lastOrder, 'ownership_source_index' => $index,
                        'ownership_cursor' => end($missing), 'source_limits' => json_encode($limits, JSON_THROW_ON_ERROR),
                        'unowned_sources' => $run->unowned_sources + count($missing), 'updated_at' => now()]);

                    return true;
                }
                $query->update(['status' => RunStatus::COMPLETED->value, 'completed_at' => now(), 'updated_at' => now()]);

                return false;
            }
            $keys = $reconciliation->checkAccount($tenant, (int) $account);
            $this->recordFindings($tenant, (int) $run->id, $keys);
            $query->update(['cursor' => $account, 'scanned_accounts' => $run->scanned_accounts + 1,
                'mismatched_accounts' => $run->mismatched_accounts + (int) ($keys !== []), 'status' => RunStatus::RUNNING->value, 'updated_at' => now()]);

            return true;
        }, 3);
    }

    private function recordFindings(int $tenant, int $run, array $keys): void
    {
        foreach (array_chunk($keys, 100) as $chunk) {
            $cases = DB::table('wallet_reconciliation_cases')->where('tenant_id', $tenant)->whereIn('deduplication_key', $chunk)
                ->get(['id', 'evidence_hash']);
            $records = $cases->map(fn ($case) => ['tenant_id' => $tenant, 'run_id' => $run, 'case_id' => $case->id,
                'evidence_hash' => $case->evidence_hash, 'detected_at' => now()])->all();
            if ($records !== []) {
                DB::table('wallet_reconciliation_run_findings')->insert($records);
            }
        }
    }
}

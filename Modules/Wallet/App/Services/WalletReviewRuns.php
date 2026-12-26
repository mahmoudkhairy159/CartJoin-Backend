<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use App\Support\ApiPagination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Contracts\WalletReconciliationServiceInterface;
use Modules\Wallet\App\Contracts\WalletReviewRunRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletSourceOwnershipRepositoryInterface;
use Modules\Wallet\App\Enums\WalletReviewRunStatus as RunStatus;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Jobs\ProcessWalletReviewRun;

final class WalletReviewRuns
{
    public function __construct(private readonly WalletReviewRunRepositoryInterface $repository, private readonly WalletSourceOwnershipRepositoryInterface $ownership) {}

    public function listing(?int $tenant, int $number = 1): array
    {
        $page = $this->repository->page($tenant, $number);

        return ['items' => $page->items(), 'pagination' => ApiPagination::metadata($page)];
    }

    public function requireRun(?int $tenant, string $publicId): object
    {
        return $this->repository->byPublicId($tenant, $publicId) ?? throw new WalletNotFoundException;
    }

    public function show(?int $tenant, string $publicId, int $page = 1): array
    {
        $run = $this->requireRun($tenant, $publicId);
        $this->repository->attachFindings($run, $page);

        return ['run' => $run];
    }

    public function start(int $tenant, string $key, bool $scheduled = false): array
    {
        return DB::transaction(function () use ($tenant, $key, $scheduled) {
            $this->repository->lockTenant($tenant);
            $run = $this->repository->byRequestKey($tenant, $key);
            if (! $run) {
                if (! $scheduled && ! Str::isUuid($key)) {
                    throw new WalletNotFoundException;
                }
                $id = (string) Str::uuid();
                $this->repository->startRun($tenant, $id, $key, $this->ownership->limits($tenant));
            } else {
                $id = $run->public_id;
                if ((int) $run->status === RunStatus::FAILED->value) {
                    $this->repository->updateRun($tenant, (int) $run->id, ['status' => RunStatus::QUEUED->value, 'updated_at' => now()]);
                }
            }
            if (! $run || (int) $run->status !== RunStatus::COMPLETED->value) {
                ProcessWalletReviewRun::dispatch($tenant, $id)->afterCommit();
            }

            return $this->show($tenant, $id);
        }, 3);
    }

    public function step(int $tenant, string $id, WalletReconciliationServiceInterface $reconciliation): bool
    {
        return DB::transaction(function () use ($tenant, $id, $reconciliation) {
            $run = $this->repository->forUpdate($tenant, $id);
            if (! $run || ! in_array((int) $run->status, [RunStatus::QUEUED->value, RunStatus::RUNNING->value], true)) {
                return false;
            }
            $account = $this->repository->nextAccount($tenant, (int) $run->cursor, (int) $run->last_account_id);
            if ($account === null) {
                $lastOrder = $run->last_order_id ?? $this->repository->lastOrderId($tenant);
                $orphans = $reconciliation->checkUnownedSources($tenant, (int) $run->source_cursor, (int) $lastOrder);
                if ($orphans !== []) {
                    $this->repository->recordFindings($tenant, (int) $run->id, array_values($orphans));
                    $this->repository->updateRun($tenant, (int) $run->id, ['status' => RunStatus::RUNNING->value, 'source_cursor' => array_key_last($orphans), 'last_order_id' => $lastOrder,
                        'unowned_sources' => $run->unowned_sources + count($orphans), 'updated_at' => now()]);

                    return true;
                }
                $limits = $run->source_limits ? json_decode($run->source_limits, true, flags: JSON_THROW_ON_ERROR) : $this->ownership->limits($tenant);
                foreach ($this->ownership->sourceTables() as $index => $table) {
                    if ($index < $run->ownership_source_index) {
                        continue;
                    }
                    $cursor = $index === (int) $run->ownership_source_index ? (int) $run->ownership_cursor : 0;
                    $missing = $this->ownership->missing($table, $tenant, $cursor, (int) ($limits[$table] ?? 0));
                    if ($missing === []) {
                        continue;
                    }
                    $keys = array_map(fn ($row) => $reconciliation->recordMissingOwner($tenant, $table, (int) $row), $missing);
                    $this->repository->recordFindings($tenant, (int) $run->id, $keys);
                    $this->repository->updateRun($tenant, (int) $run->id, ['status' => RunStatus::RUNNING->value, 'source_cursor' => $lastOrder, 'ownership_source_index' => $index,
                        'ownership_cursor' => end($missing), 'source_limits' => json_encode($limits, JSON_THROW_ON_ERROR),
                        'unowned_sources' => $run->unowned_sources + count($missing), 'updated_at' => now()]);

                    return true;
                }
                $this->repository->updateRun($tenant, (int) $run->id, ['status' => RunStatus::COMPLETED->value, 'completed_at' => now(), 'updated_at' => now()]);

                return false;
            }
            $keys = $reconciliation->checkAccount($tenant, (int) $account);
            $this->repository->recordFindings($tenant, (int) $run->id, $keys);
            $this->repository->updateRun($tenant, (int) $run->id, ['cursor' => $account, 'scanned_accounts' => $run->scanned_accounts + 1,
                'mismatched_accounts' => $run->mismatched_accounts + (int) ($keys !== []), 'status' => RunStatus::RUNNING->value, 'updated_at' => now()]);

            return true;
        }, 3);
    }
}

<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\StatementExportRepositoryInterface;
use Modules\SettlementPayout\App\Enums\StatementExportStatus;
use Modules\SettlementPayout\App\Enums\StatementExportType;
use Modules\SettlementPayout\App\Models\StatementExport;

final class StatementExportRepository extends CustomBaseRepository implements StatementExportRepositoryInterface
{
    private const MAX_ATTEMPTS = 3;

    public function model(): string
    {
        return StatementExport::class;
    }

    public function createExport(array $attributes): StatementExport
    {
        return StatementExport::create($attributes);
    }

    public function forActor(string $id, StatementExportType $type, string $guard, int $actorId, ?int $tenantId, ?int $vendorId): ?StatementExport
    {
        return StatementExport::query()->where('public_id', $id)
            ->where('statement_type', $type->value)->where('actor_surface', StatementExportType::surface($guard)->value)->where('actor_id', $actorId)
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->when($vendorId !== null, fn (Builder $query) => $query->where('vendor_id', $vendorId))
            ->where('expires_at', '>', now())->first();
    }

    public function claim(string $id): ?StatementExport
    {
        return DB::transaction(function () use ($id): ?StatementExport {
            $row = StatementExport::query()->where('public_id', $id)->where('expires_at', '>', now())
                ->where('status', StatementExportStatus::QUEUED->value)->where('available_at', '<=', now())
                ->lockForUpdate()->first();
            if ($row !== null) {
                $row->status = StatementExportStatus::PROCESSING;
                $row->attempts++;
                $row->save();
            }

            return $row;
        });
    }

    private function lease(StatementExport $row): Builder
    {
        return StatementExport::query()->whereKey($row->id)->where('status', StatementExportStatus::PROCESSING->value)
            ->where('attempts', $row->attempts)->where('expires_at', '>', now());
    }

    public function lock(StatementExport $lease): ?StatementExport
    {
        return $this->lease($lease)->lockForUpdate()->first();
    }

    public function finish(StatementExport $lease, StatementExportStatus $status, ?string $reason = null): bool
    {
        if ($status === StatementExportStatus::QUEUED && $lease->attempts >= self::MAX_ATTEMPTS) {
            $status = StatementExportStatus::FAILED;
        }

        return $this->lease($lease)->update(['status' => $status->value, 'failure_reason' => $reason,
            'available_at' => now()->addMinute()]) === 1;
    }

    public function redispatchable(): iterable
    {
        foreach (StatementExport::query()->where('status', StatementExportStatus::PROCESSING->value)
            ->where('expires_at', '>', now())->where('updated_at', '<=', now()->subMinutes(15))->orderBy('id')->limit(100)->get() as $row) {
            // Reclaim only the specific stale attempt. Late workers cannot publish it.
            $this->finish($row, StatementExportStatus::QUEUED, 'execution_stalled');
        }

        return StatementExport::query()->where('status', StatementExportStatus::QUEUED->value)
            ->where('expires_at', '>', now())->where('available_at', '<=', now())
            ->where('updated_at', '<=', now()->subMinute())->orderBy('id')->limit(100)->get();
    }

    public function expired(): iterable
    {
        return StatementExport::query()->where('expires_at', '<=', now())->oldest('id')->limit(100)->get();
    }

    public function forget(StatementExport $row): void
    {
        StatementExport::query()->whereKey($row->id)->where('expires_at', '<=', now())->delete();
    }
}

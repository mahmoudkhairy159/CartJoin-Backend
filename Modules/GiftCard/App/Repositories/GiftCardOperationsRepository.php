<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Admin\App\Models\Admin;
use Modules\GiftCard\App\Contracts\GiftCardOperationsRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardCaseKind;
use Modules\GiftCard\App\Enums\GiftCardWorkStatus;
use Modules\GiftCard\App\Models\GiftCardCase;
use Modules\GiftCard\App\Models\GiftCardExport;
use Modules\GiftCard\App\Models\GiftCardReconciliationRun;
use Modules\GiftCard\App\Repositories\Concerns\TenantScopedRepository;

final class GiftCardOperationsRepository extends TenantScopedRepository implements GiftCardOperationsRepositoryInterface
{
    public function model(): string
    {
        return GiftCardCase::class;
    }

    public function cases(?int $tenantId): Builder
    {
        return $tenantId === null ? $this->model->newQuery() : $this->queryForTenant($tenantId);
    }

    public function runs(?int $tenantId): Builder
    {
        return GiftCardReconciliationRun::query()->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId));
    }

    public function exports(int $tenantId): Builder
    {
        return GiftCardExport::query()->where('tenant_id', $tenantId);
    }

    public function latestFindings(?int $tenantId): iterable
    {
        $lastRuns = $this->runs($tenantId)->where('status', GiftCardWorkStatus::SUCCEEDED->value)
            ->selectRaw('MAX(id)')->groupBy('tenant_id');

        return DB::table('gift_card_reconciliation_findings')->whereIn('run_id', $lastRuns)
            ->when($tenantId !== null, fn (QueryBuilder $query) => $query->where('tenant_id', $tenantId))
            ->select('tenant_id', 'snapshot')->cursor();
    }

    public function source(string $table, int $tenantId): QueryBuilder
    {
        return DB::table($table)->where('tenant_id', $tenantId);
    }

    public function activeAdmins(): iterable
    {
        return Admin::query()->with('role')->where('is_active', 1)->where('blocked', 0)->lazyById();
    }

    public function admin(int $id): Admin
    {
        return Admin::query()->whereKey($id)->firstOrFail();
    }

    public function reserveNotification(GiftCardCase $case, int $sequence, string $surface, int $recipientId): bool
    {
        return DB::table('gift_card_case_notifications')->insertOrIgnore([
            'tenant_id' => $case->tenant_id,
            'case_id' => $case->id,
            'sequence' => $sequence,
            'recipient_type' => $surface,
            'recipient_id' => $recipientId,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    public function appendCaseEvent(GiftCardCase $case, string $action, ?int $actorId, ?string $actorType, ?string $reason, array $details): void
    {
        DB::table('gift_card_case_events')->insert([
            'tenant_id' => $case->tenant_id,
            'case_id' => $case->id,
            'action' => $action,
            'actor_id' => $actorId,
            'actor_type' => $actorType,
            'reason' => $reason,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function storeFinding(GiftCardReconciliationRun $run, GiftCardCase $case, array $snapshot): void
    {
        if ((int) $run->tenant_id !== (int) $case->tenant_id) {
            throw new LogicException('A gift-card finding must belong to the same tenant as its run and case.');
        }

        DB::table('gift_card_reconciliation_findings')->insert([
            'tenant_id' => $run->tenant_id,
            'run_id' => $run->id,
            'case_id' => $case->id,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function caseForFinding(int $tenantId, GiftCardCaseKind $kind, string $fingerprint, array $defaults): GiftCardCase
    {
        $case = $this->cases($tenantId)->firstOrCreate([
            'tenant_id' => $tenantId,
            'kind' => $kind->value,
            'fingerprint' => $fingerprint,
        ], $defaults);
        $this->ensurePersisted($case);

        return $case;
    }

    public function saveCase(GiftCardCase $case, array $changes = []): void
    {
        $this->persist($case->fill($changes));
    }

    public function runForOperation(int $tenantId, string $key, array $defaults): GiftCardReconciliationRun
    {
        $run = $this->runs($tenantId)->firstOrCreate([
            'tenant_id' => $tenantId,
            'operation_key' => $key,
        ], $defaults);
        $this->ensurePersisted($run);

        return $run;
    }

    public function updateRun(GiftCardReconciliationRun $run, array $changes): void
    {
        $this->persist($run->fill($changes));
    }

    public function failRun(int $tenantId, string $publicId): void
    {
        $this->runs($tenantId)->where('public_id', $publicId)
            ->where('status', '!=', GiftCardWorkStatus::SUCCEEDED->value)
            ->update(['status' => GiftCardWorkStatus::FAILED->value, 'finished_at' => now()]);
    }

    public function createExport(int $tenantId, int $actorId, string $publicId): GiftCardExport
    {
        $export = new GiftCardExport([
            'tenant_id' => $tenantId,
            'public_id' => $publicId,
            'actor_id' => $actorId,
            'status' => GiftCardWorkStatus::QUEUED->value,
        ]);
        $this->persist($export);

        return $export;
    }

    public function pendingExport(int $tenantId, int $actorId, string $publicId): ?GiftCardExport
    {
        $export = $this->pendingExports($tenantId, $publicId)->first();
        if ($export !== null && (int) $export->actor_id !== $actorId) {
            throw new LogicException('Gift card export actor does not match the queued request.');
        }

        return $export;
    }

    public function updateExport(GiftCardExport $export, array $changes): void
    {
        $this->persist($export->fill($changes));
    }

    public function failExport(int $tenantId, int $actorId, string $publicId): void
    {
        $this->pendingExports($tenantId, $publicId)->where('actor_id', $actorId)
            ->update([
                'status' => GiftCardWorkStatus::FAILED->value,
                'finished_at' => now(),
                'expires_at' => now()->addDays(7),
            ]);
    }

    public function deleteExpiredExport(int $tenantId, int $id): void
    {
        $this->exports($tenantId)->whereKey($id)->where('expires_at', '<=', now())->delete();
    }

    private function pendingExports(int $tenantId, string $publicId): Builder
    {
        return $this->exports($tenantId)->where('public_id', $publicId)
            ->whereIn('status', [GiftCardWorkStatus::QUEUED->value, GiftCardWorkStatus::RUNNING->value])
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** Eloquent firstOrCreate can return an unsaved model after a listener veto. */
    private function ensurePersisted(Model $record): void
    {
        if (! $record->exists) {
            throw new \RuntimeException('Gift card record could not be saved.');
        }
    }
}

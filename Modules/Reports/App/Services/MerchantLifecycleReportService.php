<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Reports\App\Contracts\MerchantLifecycleAggregateInterface;
use Modules\Reports\App\Contracts\MerchantLifecycleReportRepositoryInterface;
use Modules\Reports\App\Contracts\MerchantLifecycleReportServiceInterface;
use Modules\Reports\App\Enums\CohortActorType;
use Modules\Reports\App\Enums\CohortWorkStatus;
use Modules\Reports\App\Jobs\ExportMerchantLifecycle;
use Modules\Reports\App\Jobs\GenerateMerchantLifecycle;
use Modules\Reports\App\Models\MerchantLifecycleExport;
use Modules\Reports\App\Support\MerchantLifecycleJsonDocument;
use Modules\Reports\App\Support\MerchantLifecyclePeriod;

/** Shares the established Reports actor/work vocabulary; cohort storage and definitions are untouched. */
final readonly class MerchantLifecycleReportService implements MerchantLifecycleReportServiceInterface
{
    public function __construct(private MerchantLifecycleReportRepositoryInterface $repository, private TenantContextInterface $context) {}

    public function read(?int $tenantId, ?int $vendorId, array $input): array
    {
        $this->scope($tenantId, $vendorId);
        $period = MerchantLifecyclePeriod::fromInput($input);
        $snapshot = $this->repository->snapshot($tenantId, $vendorId, $period->from, $period->to)
            ?? ['report_type' => 'merchant-lifecycle', 'available' => false, 'reason' => 'not_generated'];
        $latest = $this->repository->latestGeneration($tenantId, $vendorId, $period->from, $period->to);
        $snapshot['generation'] = $latest ? ['id' => $latest->public_id, 'status' => $this->label($latest->status)] : null;
        if ($snapshot['available']) {
            $snapshot['expected_as_of'] = CarbonImmutable::parse($period->asOf, 'UTC')->toIso8601String();
            $snapshot['stale'] = $snapshot['as_of'] !== $snapshot['expected_as_of'];
            $snapshot['stale_reason'] = $snapshot['stale'] ? 'new_observation_day' : null;
        }

        return $snapshot;
    }

    public function generate(?int $tenantId, ?int $vendorId, string $guard, int $actorId, array $input): array
    {
        $this->scope($tenantId, $vendorId);
        $this->actor($guard, $actorId, $tenantId, $vendorId, 'reports.generate');
        $period = MerchantLifecyclePeriod::fromInput($input);
        $identity = ['scope_key' => $this->repository->scopeKey($tenantId, $vendorId), 'period_start' => $period->from,
            'period_end' => $period->to, 'as_of' => $period->asOf, 'definition_version' => 1];
        $row = $this->repository->createGeneration($identity, ['public_id' => (string) Str::uuid(), 'tenant_id' => $tenantId,
            'vendor_id' => $vendorId, 'actor_type' => CohortActorType::fromGuard($guard)->value, 'actor_id' => $actorId,
            'status' => CohortWorkStatus::QUEUED->value, 'attempts' => 0, 'available_at' => now()]);
        if ($row->status === CohortWorkStatus::QUEUED->value) {
            $this->dispatch(false, (int) $row->id);
        }

        return ['generation_id' => $row->public_id, 'status' => $this->label($this->repository->generationForScope($tenantId, $vendorId, $row->public_id)->status)];
    }

    public function status(?int $tenantId, ?int $vendorId, string $id): array
    {
        $this->scope($tenantId, $vendorId);

        return ['status' => $this->label($this->repository->generationForScope($tenantId, $vendorId, $id)->status)];
    }

    public function process(int $id): void
    {
        $work = $this->repository->claim(false, $id);
        if (! $work) {
            return;
        }
        try {
            $this->workActor($work, 'reports.generate');
            $data = $this->inScope($work, fn () => app(MerchantLifecycleAggregateInterface::class)->generateAt(
                $work->tenant_id, $work->vendor_id, $work->period_start, $work->period_end, $work->as_of->format('Y-m-d H:i:s')));
            $this->inScope($work, fn () => DB::transaction(function () use ($work, $data): void {
                $lease = $this->repository->publicationLease($work);
                if (! $lease) {
                    return;
                }
                $this->workActor($work, 'reports.generate');
                $this->scope($work->tenant_id, $work->vendor_id);
                $existing = $this->repository->snapshot($work->tenant_id, $work->vendor_id, $work->period_start, $work->period_end);
                if (! $existing || CarbonImmutable::parse($existing['as_of'])->lte($work->as_of)) {
                    $this->repository->storeSnapshot($work, ['report_type' => 'merchant-lifecycle', 'available' => true,
                        'period_start' => $work->period_start, 'period_end' => $work->period_end,
                        'as_of' => $work->as_of->toIso8601String(), 'definition_version' => 1,
                        'generated_at' => now()->utc()->toIso8601String(), 'data' => $data]);
                }
                $this->repository->complete(false, $work, []);
            }));
        } catch (\Throwable $e) {
            $this->repository->fail(false, $work, $e::class);
        }
    }

    public function export(?int $tenantId, ?int $vendorId, string $guard, int $actorId, array $input): array
    {
        $this->scope($tenantId, $vendorId);
        $this->actor($guard, $actorId, $tenantId, $vendorId, 'reports.export');
        $period = MerchantLifecyclePeriod::fromInput($input);
        $snapshot = $this->repository->snapshot($tenantId, $vendorId, $period->from, $period->to);
        abort_unless($snapshot['available'] ?? false, 409);
        $row = $this->repository->createExport(['public_id' => (string) Str::uuid(), 'scope_key' => $this->repository->scopeKey($tenantId, $vendorId),
            'tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'period_start' => $period->from, 'period_end' => $period->to,
            'as_of' => CarbonImmutable::parse($snapshot['as_of']), 'definition_version' => 1,
            'request_day' => now()->utc()->toDateString(), 'status' => CohortWorkStatus::QUEUED->value, 'attempts' => 0, 'available_at' => now(), 'expires_at' => now()->addDay(),
            'actor_type' => CohortActorType::fromGuard($guard)->value, 'actor_id' => $actorId]);
        if ($row->status === CohortWorkStatus::QUEUED->value) {
            $this->dispatch(true, (int) $row->id);
        }

        return ['job_id' => $row->public_id];
    }

    public function exportStatus(?int $tenantId, ?int $vendorId, string $guard, int $actorId, string $id): array
    {
        $row = $this->accessibleExport($tenantId, $vendorId, $guard, $actorId, $id);

        return ['status' => $this->label($row->status), 'expires_at' => $row->expires_at->toIso8601String()];
    }

    public function download(?int $tenantId, ?int $vendorId, string $guard, int $actorId, string $id): string
    {
        $row = $this->accessibleExport($tenantId, $vendorId, $guard, $actorId, $id);
        abort_unless($row->status === CohortWorkStatus::READY->value && $row->path === $this->filePath($row)
            && Storage::disk('local')->exists($row->path), 404);

        return Storage::disk('local')->path($row->path);
    }

    private function accessibleExport(?int $tenant, ?int $vendor, string $guard, int $actorId, string $id): MerchantLifecycleExport
    {
        $this->scope($tenant, $vendor);
        $row = $this->repository->exportForScope($tenant, $vendor, $id);
        abort_unless($row->actor_type === CohortActorType::fromGuard($guard)->value && $row->actor_id === $actorId && $row->expires_at->isFuture(), 404);
        $this->actor($guard, $actorId, $tenant, $vendor, 'reports.export');

        return $row;
    }

    public function processExport(int $id): void
    {
        $work = $this->repository->claim(true, $id);
        if (! $work) {
            return;
        }
        $path = null;
        try {
            $this->workActor($work, 'reports.export');
            $snapshot = $this->inScope($work, fn () => $this->repository->snapshot($work->tenant_id, $work->vendor_id, $work->period_start, $work->period_end));
            if (! $snapshot || CarbonImmutable::parse($snapshot['as_of'])->ne($work->as_of)) {
                throw new \RuntimeException('Snapshot changed; request a fresh export.');
            }
            $path = $this->filePath($work);
            if (! Storage::disk('local')->put($path, json_encode(\Modules\Reports\App\Support\ReportExportMoney::format(MerchantLifecycleJsonDocument::normalize($snapshot)), JSON_THROW_ON_ERROR))) {
                throw new \RuntimeException('Private export storage unavailable.');
            }
            $accepted = DB::transaction(function () use ($work, $path): bool {
                $lease = $this->repository->lease(true, $work);
                if (! $lease || ! $lease->expires_at->isFuture()) {
                    return false;
                }
                $this->workActor($work, 'reports.export');

                return $this->repository->complete(true, $work, ['path' => $path]);
            });
            if (! $accepted) {
                $this->discardUnaccepted($work, $path);
            }
        } catch (\Throwable $e) {
            $this->repository->fail(true, $work, $e::class);
            if ($path !== null) {
                $this->discardUnaccepted($work, $path);
            }
        }
    }

    private function discardUnaccepted(Model $work, string $path): void
    {
        try {
            if (! $this->repository->acceptedFile((int) $work->id, $path)) {
                Storage::disk('local')->delete($path);
            }
        } catch (\Throwable) { /* Unknown commit acknowledgement: retain privately instead of deleting an accepted file. */
        }
    }

    private function filePath(Model $row, ?int $attempt = null): string
    {
        return 'merchant-lifecycle/'.$row->public_id.'-'.($attempt ?? $row->attempts).'.json';
    }

    private function inScope(Model $work, callable $action): mixed
    {
        if ($work->tenant_id === null) {
            return $this->context->central($action);
        }

        return $this->context->run($this->repository->tenant($work->tenant_id), Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, $action);
    }

    private function workActor(Model $work, string $permission): void
    {
        $this->actor(CohortActorType::from($work->actor_type)->guard(), $work->actor_id, $work->tenant_id, $work->vendor_id, $permission);
    }

    private function actor(string $guard, int $id, ?int $tenantId, ?int $vendorId, string $permission): void
    {
        abort_unless(in_array($guard, ['admin-api', 'tenant-api', 'vendor-api'], true), 404);
        $actor = Auth::guard($guard)->getProvider()->retrieveById($id);
        abort_unless($actor && (bool) $actor->is_active && ! (bool) $actor->blocked && $actor->deleted_by_user_at === null && $actor->hasPermission($permission), 404);
        abort_if($guard === 'tenant-api' && ($actor->branch_access_restricted || (int) $actor->tenant_id !== $tenantId), 404);
        abort_if($guard === 'vendor-api' && ((int) $actor->vendor_id !== $vendorId || ! $this->repository->vendorApproved($tenantId, $vendorId)), 404);
    }

    private function scope(?int $tenantId, ?int $vendorId): void
    {
        abort_if($tenantId !== null && (($this->context->id() !== null && $this->context->id() !== $tenantId) || ! $this->repository->tenantExists($tenantId)), 404);
        abort_if($vendorId !== null && ! $this->repository->vendorApproved($tenantId, $vendorId), 404);
    }

    private function label(int $status): string
    {
        return CohortWorkStatus::from($status)->wireName();
    }

    private function dispatch(bool $export, int $id): void
    {
        try {
            $export ? ExportMerchantLifecycle::dispatch($id) : GenerateMerchantLifecycle::dispatch($id);
        } catch (\Throwable) { /* Durable work remains queued; bounded maintenance repairs broker loss. */
        }
    }

    public function repair(): void
    {
        foreach ($this->repository->expiredFiles() as $row) {
            try {
                if (! Str::isUuid($row->public_id)) {
                    continue;
                }
                $paths = array_map(fn ($attempt) => $this->filePath($row, $attempt), [1, 2, 3]);
                if (Storage::disk('local')->delete($paths)) {
                    $this->repository->clearExpiredFile((int) $row->id, $row->public_id);
                }
            } catch (\Throwable $e) {
                Log::warning('Deferred private operations export expiry cleanup.', ['export_id' => $row->id, 'error_class' => $e::class]);
            }
        }
        foreach ($this->repository->recoverWork() as $kind => $ids) {
            foreach ($ids as $id) {
                $this->dispatch($kind === 'export', (int) $id);
            }
        }
    }
}

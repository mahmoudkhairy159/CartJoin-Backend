<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Reports\App\Contracts\CohortReportRepositoryInterface;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Contracts\CommerceReportSnapshotRepositoryInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Enums\CohortActorType;
use Modules\Reports\App\Enums\CohortWorkStatus;
use Modules\Reports\App\Jobs\ExportCustomerCohortSnapshot;
use Modules\Reports\App\Jobs\GenerateCustomerCohortSnapshot;
use Modules\Reports\App\Services\Generators\CustomerCohortGenerator;
use Modules\Reports\App\Support\CohortPeriod;
use Modules\Reports\App\Support\ReportExportMoney;

final readonly class CohortReportService implements CohortReportServiceInterface
{
    public function __construct(private readonly CommerceReportSnapshotRepositoryInterface $snapshots, private CohortReportRepositoryInterface $repository, private ReportServiceInterface $reports, private TenantContextInterface $context) {}

    public function read(?int $tenantId, ?int $vendorId, array $input): array
    {
        $this->scope($tenantId, $vendorId);
        $period = CohortPeriod::fromInput($input);
        $result = $this->reports->read('customer-cohorts', $tenantId, $vendorId, 'monthly', $period->from, $period->to);
        $latest = $this->repository->latestGeneration($tenantId, $vendorId, $period->from, $period->to);
        $result['generation'] = $latest ? ['id' => $latest->public_id, 'status' => $this->label($latest->status)] : null;
        if ($result['available']) {
            $result['expected_as_of'] = CarbonImmutable::parse($period->asOf, 'UTC')->toIso8601String();
            $result['stale'] = ($result['as_of'] ?? null) !== $result['expected_as_of'];
            $result['stale_reason'] = $result['stale'] ? 'new_observation_day' : null;
        }

        return $result;
    }

    public function generate(?int $tenantId, ?int $vendorId, string $actorType, int $actorId, array $input): array
    {
        $this->scope($tenantId, $vendorId);
        $this->actor($actorType, $actorId, $tenantId, $vendorId, 'reports.generate');
        $period = CohortPeriod::fromInput($input);
        $identity = ['scope_key' => $this->repository->scopeKey($tenantId, $vendorId), 'period_start' => $period->from, 'period_end' => $period->to, 'as_of' => $period->asOf, 'definition_version' => 1];
        $row = $this->repository->createGeneration($identity, ['public_id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'status' => CohortWorkStatus::QUEUED->value, 'attempts' => 0, 'available_at' => now(), 'actor_type' => CohortActorType::fromGuard($actorType)->value, 'actor_id' => $actorId]);
        if ((int) $row->status === CohortWorkStatus::QUEUED->value) {
            try {
                GenerateCustomerCohortSnapshot::dispatch((int) $row->id);
            } catch (\Throwable) {/* Retained queued work is repaired by the scheduler. */
            }
        }

        return ['generation_id' => $row->public_id, 'status' => $this->label($row->fresh()->status)];
    }

    public function status(?int $tenantId, ?int $vendorId, string $id): array
    {
        $this->scope($tenantId, $vendorId);
        $row = $this->repository->query($tenantId, $vendorId)->where('public_id', $id)->firstOrFail();

        return ['status' => $this->label($row->status)];
    }

    public function process(int $id): void
    {
        $row = DB::transaction(function () use ($id) {
            $row = $this->repository->generation($id, true);
            if (! $row || (int) $row->status !== CohortWorkStatus::QUEUED->value || $row->available_at->isFuture()) {
                return null;
            }
            $row->update(['status' => CohortWorkStatus::PROCESSING->value, 'attempts' => $row->attempts + 1]);

            return $row;
        });
        if (! $row) {
            return;
        }
        try {
            $this->actor(CohortActorType::from($row->actor_type)->guard(), (int) $row->actor_id, $row->tenant_id, $row->vendor_id, 'reports.generate');
            $work = function () use ($row): void {
                $this->scope($row->tenant_id, $row->vendor_id);
                // A delayed job retains its original observation cutoff. No future observations leak in.
                $generator = app(CustomerCohortGenerator::class);
                $data = $generator->generateAt($row->tenant_id, $row->vendor_id, $row->period_start, $row->period_end, $row->as_of);
                DB::transaction(function () use ($row, $data): void {
                    $this->repository->lockPeriod($row);
                    $lease = $this->repository->generation((int) $row->id, true);
                    if (! $lease || (int) $lease->status !== CohortWorkStatus::PROCESSING->value || (int) $lease->attempts !== (int) $row->attempts) {
                        return;
                    }
                    if ($this->repository->newerReady($row)) {
                        $lease->update(['status' => CohortWorkStatus::READY->value, 'error_class' => null]);

                        return;
                    }
                    $this->snapshots->replace([
                        'tenant_id' => $row->tenant_id, 'report_type' => $row->vendor_id === null ? 'customer-cohorts' : 'vendor_'.$row->vendor_id.'_customer-cohorts',
                        'period_granularity' => 'monthly', 'period_start' => $row->period_start, 'period_end' => $row->period_end,
                        'data' => ['report_type' => 'customer-cohorts', 'period_start' => $row->period_start, 'period_end' => $row->period_end, 'available' => true,
                            'as_of' => $data['_as_of'], 'definition_version' => 1, 'generated_at' => now()->utc()->toIso8601String(), 'data' => array_diff_key($data, array_flip(['_as_of', '_definition_version']))],
                        'generated_at' => now()]);
                    $lease->update(['status' => CohortWorkStatus::READY->value, 'error_class' => null]);
                });
            };
            if ($row->tenant_id === null) {
                $this->context->central($work);
            } else {
                $tenant = $this->repository->tenant((int) $row->tenant_id);
                $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, $work);
            }
        } catch (\Throwable $e) {
            $this->repository->failGeneration($row, $e::class);
        }
    }

    public function export(?int $tenantId, ?int $vendorId, string $actorType, int $actorId, array $input): array
    {
        $this->scope($tenantId, $vendorId);
        $this->actor($actorType, $actorId, $tenantId, $vendorId, 'reports.export');
        $period = CohortPeriod::fromInput($input);
        $snapshot = $this->reports->read('customer-cohorts', $tenantId, $vendorId, 'monthly', $period->from, $period->to);
        abort_unless($snapshot['available'] ?? false, 409);
        $row = $this->repository->createExport(['public_id' => (string) Str::uuid(), 'scope_key' => $this->repository->scopeKey($tenantId, $vendorId),
            'tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'period_start' => $period->from, 'period_end' => $period->to, 'as_of' => CarbonImmutable::parse($snapshot['as_of']),
            'status' => CohortWorkStatus::QUEUED->value, 'attempts' => 0, 'available_at' => now(), 'expires_at' => now()->addDay(), 'actor_type' => CohortActorType::fromGuard($actorType)->value, 'actor_id' => $actorId]);
        try {
            ExportCustomerCohortSnapshot::dispatch((int) $row->id);
        } catch (\Throwable) {
        }

        return ['job_id' => $row->public_id];
    }

    public function exportStatus(string $id, string $actorType, int $actorId): ?array
    {
        $row = $this->repository->exportByPublicId($id);
        if (! $row) {
            return null;
        }
        $this->exportAccess($row, $actorType, $actorId);

        return ['status' => $this->label($row->status)];
    }

    public function download(string $id, string $actorType, int $actorId): string
    {
        $row = $this->repository->exportByPublicId($id) ?? abort(404);
        $this->exportAccess($row, $actorType, $actorId);
        abort_unless((int) $row->status === CohortWorkStatus::READY->value && $row->path === 'cohort-reports/'.$row->public_id.'-'.$row->attempts.'.json' && Storage::disk('local')->exists($row->path), 404);

        return Storage::disk('local')->path($row->path);
    }

    public function downloadOrNull(string $id, string $actorType, int $actorId): ?string
    {
        if ($this->repository->exportByPublicId($id) === null) {
            return null;
        }

        return $this->download($id, $actorType, $actorId);
    }

    private function exportAccess($row, string $actorType, int $actorId): void
    {
        abort_unless($row->actor_type === CohortActorType::fromGuard($actorType)->value && (int) $row->actor_id === $actorId && $row->expires_at->isFuture(), 404);
        $this->actor($actorType, $actorId, $row->tenant_id, $row->vendor_id, 'reports.export');
        // Central admin exports are bound to the scope captured in the job; scoped guards must match current workspace.
        if ($actorType !== 'admin-api') {
            $this->scope($row->tenant_id, $row->vendor_id);
        }
    }

    public function processExport(int $id): void
    {
        $row = DB::transaction(function () use ($id) {
            $r = $this->repository->exportById($id, true);
            if (! $r || (int) $r->status !== CohortWorkStatus::QUEUED->value || $r->available_at->isFuture() || $r->expires_at->isPast()) {
                return null;
            }$r->update(['status' => CohortWorkStatus::PROCESSING->value, 'attempts' => $r->attempts + 1]);

            return $r;
        });
        if (! $row) {
            return;
        }
        $path = null;
        try {
            $this->actor(CohortActorType::from($row->actor_type)->guard(), (int) $row->actor_id, $row->tenant_id, $row->vendor_id, 'reports.export');
            $work = function () use ($row): array {
                $this->scope($row->tenant_id, $row->vendor_id);

                return $this->reports->read('customer-cohorts', $row->tenant_id, $row->vendor_id, 'monthly', $row->period_start, $row->period_end);
            };
            $snapshot = $row->tenant_id === null ? $this->context->central($work) : $this->context->run($this->repository->tenant((int) $row->tenant_id), Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, $work);
            if (! ($snapshot['available'] ?? false) || CarbonImmutable::parse($snapshot['as_of'])->ne($row->as_of)) {
                throw new \RuntimeException('Snapshot changed; request a fresh export.');
            }
            $path = 'cohort-reports/'.$row->public_id.'-'.$row->attempts.'.json';
            if (! Storage::disk('local')->put($path, json_encode(ReportExportMoney::format($snapshot), JSON_THROW_ON_ERROR))) {
                throw new \RuntimeException('Private export storage unavailable.');
            }
            $accepted = DB::transaction(function () use ($row, $path): bool {
                $lease = $this->repository->exportById((int) $row->id, true);
                if ($lease && (int) $lease->status === CohortWorkStatus::PROCESSING->value && (int) $lease->attempts === (int) $row->attempts) {
                    $lease->update(['status' => CohortWorkStatus::READY->value, 'path' => $path, 'error_class' => null]);

                    return true;
                }

                return false;
            });
            if (! $accepted) {
                $this->discardUnretainedAttempt((int) $row->id, $path);
            }
        } catch (\Throwable $e) {
            $this->repository->failExport($row, $e::class);
            if ($path !== null) {
                $this->discardUnretainedAttempt((int) $row->id, $path);
            }
        }
    }

    private function discardUnretainedAttempt(int $id, string $path): void
    {
        try {
            // A commit acknowledgement can fail after persistence. Never delete an accepted file.
            if (! $this->repository->acceptedFile($id, $path)) {
                Storage::disk('local')->delete($path);
            }
        } catch (\Throwable) { /* Unknown acknowledgement state: retain privately for safe diagnosis. */
        }
    }

    public function repair(): void
    {
        foreach ($this->repository->expiredFiles() as $row) {
            if ($row->path === 'cohort-reports/'.$row->public_id.'-'.$row->attempts.'.json' && Storage::disk('local')->delete($row->path)) {
                $this->repository->clearExpiredFile((int) $row->id, $row->path);
            }
        }
        $ids = $this->repository->recoverWork();
        foreach ($ids['generation'] as $id) {
            try {
                GenerateCustomerCohortSnapshot::dispatch((int) $id);
            } catch (\Throwable) {
            }
        }
        foreach ($ids['export'] as $id) {
            try {
                ExportCustomerCohortSnapshot::dispatch((int) $id);
            } catch (\Throwable) {
            }
        }
    }

    private function label(int $status): string
    {
        return CohortWorkStatus::from($status)->wireName();
    }

    private function scope(?int $tenantId, ?int $vendorId): void
    {
        abort_if($tenantId !== null && (($this->context->id() !== null && $this->context->id() !== $tenantId) || ! $this->repository->tenantExists($tenantId)), 404);
        abort_if($vendorId !== null && ($tenantId === null || ! $this->repository->vendorApproved($tenantId, $vendorId)), 404);
    }

    private function actor(string $guard, int $id, ?int $tenantId, ?int $vendorId, string $permission): void
    {
        abort_unless(in_array($guard, ['admin-api', 'tenant-api', 'vendor-api'], true), 404);
        $actor = Auth::guard($guard)->getProvider()->retrieveById($id);
        abort_unless($actor && ($actor->is_active === null || (bool) $actor->is_active) && ! (bool) $actor->blocked && $actor->deleted_by_user_at === null && $actor->hasPermission($permission), 404);
        abort_if($guard === 'tenant-api' && ($actor->branch_access_restricted || (int) $actor->tenant_id !== $tenantId), 404);
        abort_if($guard === 'vendor-api' && ((int) $actor->vendor_id !== $vendorId || ! $this->repository->vendorApproved($tenantId, $vendorId)), 404);
    }
}

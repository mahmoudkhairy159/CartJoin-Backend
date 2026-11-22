<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Contracts\ProfitSnapshotRefreshRepositoryInterface;
use Modules\Reports\App\Contracts\ReportExportFileRepositoryInterface;
use Modules\Reports\App\Contracts\ReportGeneratorInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\DTOs\ReportExportDownload;
use Modules\Reports\App\Enums\CohortActorType;
use Modules\Reports\App\Enums\CohortWorkStatus;
use Modules\Reports\App\Enums\ReportGranularity;
use Modules\Reports\App\Exceptions\ExportAccessRevokedException;
use Modules\Reports\App\Exceptions\ProfitDefinitionUnavailableException;
use Modules\Reports\App\Exceptions\ReportUnavailableException;
use Modules\Reports\App\Jobs\ExportReportJob;
use Modules\Reports\App\Jobs\ExportTenantReportJob;
use Modules\Reports\App\Jobs\GenerateProfitSnapshot;
use Modules\Reports\App\Models\CommerceReportSnapshot;
use Modules\Reports\App\Models\ReportExportFile;
use Modules\Reports\App\Repositories\CommerceReportSnapshotRepository;
use Modules\Reports\App\Services\Generators\ProfitReport;
use Modules\Tenant\App\Contracts\TenantExistenceReadInterface;
use Modules\Vendor\App\Contracts\VendorWorkspaceReadInterface;

class ReportService implements ReportServiceInterface
{
    private const GUARDS = ['admin-api', 'tenant-api', 'vendor-api'];

    /** @param array<string, ReportGeneratorInterface> $generators */
    public function __construct(
        private readonly CommerceReportSnapshotRepository $snapshots,
        private readonly ReportExportFileRepositoryInterface $exports,
        private readonly TenantExistenceReadInterface $tenants,
        private readonly VendorWorkspaceReadInterface $vendors,
        private readonly TenantContextInterface $context,
        private readonly array $generators,
    ) {}

    public function generateSnapshot(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end): CommerceReportSnapshot
    {
        if ($type !== 'profit') {
            return $this->buildSnapshot($type, $tenantId, $vendorId, $granularity, $start, $end);
        }

        // Refresh, scheduled generation and export can target the same period.
        // Take the same lock before observing facts or publishing a snapshot.
        $identity = hash('sha256', json_encode([$tenantId, $vendorId, $granularity, $start, $end], JSON_THROW_ON_ERROR));

        return Cache::lock('profit-snapshot:'.$identity, 900)->block(10,
            fn () => $this->buildSnapshot($type, $tenantId, $vendorId, $granularity, $start, $end));
    }

    private function buildSnapshot(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end): CommerceReportSnapshot
    {
        $generator = $this->generator($type);
        $generatedAt = now();
        $data = $type === 'profit'
            ? DB::transaction(fn () => $generator->generate($tenantId, $vendorId, $start, $end))
            : $generator->generate($tenantId, $vendorId, $start, $end);

        $metadata = [];
        if ($type === 'profit') {
            $metadata = [
                'definition_version' => ProfitReport::DEFINITION_VERSION,
                'generated_at' => $generatedAt->copy()->utc()->toIso8601String(),
            ];
        }
        if ($type === 'customer-cohorts') {
            $metadata = ['as_of' => $data['_as_of'], 'definition_version' => $data['_definition_version'], 'generated_at' => now()->utc()->toIso8601String()];
            unset($data['_as_of'], $data['_definition_version']);
        }

        return $this->snapshots->replace(['tenant_id' => $tenantId, 'report_type' => $this->storageType($type, $vendorId), 'period_granularity' => $granularity, 'period_start' => $start, 'period_end' => $end, 'data' => ['report_type' => $type, 'period_start' => $start, 'period_end' => $end, 'available' => true, 'data' => $data] + $metadata, 'generated_at' => $type === 'profit' ? $generatedAt : now()]);
    }

    public function read(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end): array
    {
        if (! isset($this->generators[$type])) {
            return ['report_type' => $type, 'available' => false, 'reason' => 'not_yet_available'];
        }
        $snapshot = $this->snapshots->exact($tenantId, $this->storageType($type, $vendorId), $granularity, $start, $end);
        if ($type === 'profit') {
            $current = ($snapshot->data['definition_version'] ?? null) === ProfitReport::DEFINITION_VERSION;
            if (! $current || $snapshot->generated_at === null || $snapshot->generated_at->lt(now()->subMinutes(15))) {
                GenerateProfitSnapshot::dispatch($tenantId, $vendorId, $granularity, $start, $end);
                if (! $current) {
                    return ['report_type' => $type, 'available' => false, 'reason' => 'refresh_queued'];
                }
            }
        }

        return $snapshot?->data ?? ['report_type' => $type, 'available' => false, 'reason' => 'not_yet_available'];
    }

    public function export(string $type, ?int $tenantId, ?int $vendorId, string $granularity, string $start, string $end, string $actorType, int $actorId): string
    {
        $jobId = (string) Str::uuid();
        // Durable ownership row: survives cache eviction and actor deletion so the
        // artifact can be downloaded while valid and deleted once expired. The
        // request tuple (identity, scope, report window, expiry) is frozen here.
        $this->exports->createExport(['public_id' => $jobId, 'report_type' => $type, 'tenant_id' => $tenantId, 'vendor_id' => $vendorId,
            'period_granularity' => ReportGranularity::fromWire($granularity)->value, 'period_start' => $start, 'period_end' => $end,
            'status' => CohortWorkStatus::QUEUED->value, 'attempts' => 0, 'available_at' => now(), 'expires_at' => now()->addDay(),
            'actor_type' => CohortActorType::fromGuard($actorType)->value, 'actor_id' => $actorId]);
        Cache::put(self::cacheKey($jobId), ['status' => 'queued', 'actor_type' => $actorType, 'actor_id' => $actorId, 'report_type' => $type, 'definition_version' => null], now()->addDay());
        if ($tenantId === null) {
            ExportReportJob::dispatch($jobId, $type, $vendorId, $granularity, $start, $end, $actorType, $actorId)->onQueue('exports');
        } else {
            ExportTenantReportJob::dispatch($jobId, $type, $tenantId, $vendorId, $granularity, $start, $end, $actorType, $actorId)->onQueue('exports');
        }

        return $jobId;
    }

    public function exportStatus(string $jobId, string $actorType, int $actorId): array
    {
        $cohort = app(CohortReportServiceInterface::class)->exportStatus($jobId, $actorType, $actorId);
        if ($cohort !== null) {
            return $cohort;
        }
        if ($row = $this->resolveAccessibleExport($jobId, $actorType, $actorId)) {
            return $this->durableStatus($row, $actorType, $actorId);
        }
        $status = Cache::get(self::cacheKey($jobId));
        if (! is_array($status) || $status['actor_type'] !== $actorType || (int) $status['actor_id'] !== $actorId) {
            abort(404);
        }
        if (($status['status'] ?? null) === 'ready') {
            $profitVersion = ($status['report_type'] ?? null) === 'profit' ? ($status['definition_version'] ?? null)
                : (! isset($status['report_type']) ? app(ProfitSnapshotRefreshRepositoryInterface::class)->artifactProfitVersion($jobId) : false);
            if ((($status['report_type'] ?? null) === 'profit' || $profitVersion !== false) && $profitVersion !== ProfitReport::DEFINITION_VERSION) {
                return ['status' => 'failed', 'reason' => 'definition_changed', 'actor_type' => $actorType, 'actor_id' => $actorId];
            }
        }

        return $status;
    }

    public function download(string $jobId, string $actorType, int $actorId): ReportExportDownload
    {
        abort_unless(Str::isUuid($jobId), 404);
        if ($row = $this->resolveAccessibleExport($jobId, $actorType, $actorId)) {
            $path = $this->artifactPath($row->public_id);
            abort_unless((int) $row->status === CohortWorkStatus::READY->value
                && $row->path === $path
                && ($row->report_type !== 'profit' || (int) ($row->definition_version ?? 0) === ProfitReport::DEFINITION_VERSION)
                && Storage::disk('local')->exists($path), 404);

            return new ReportExportDownload($this->safeArtifactLocation($path), $this->attachmentName($row->report_type));
        }

        return $this->legacyDownload($jobId, $actorType, $actorId);
    }

    public function findExportRun(string $jobId): ?ReportExportFile
    {
        return $this->exports->byPublicIdForWork($jobId);
    }

    public function claimExportRun(ReportExportFile $row): bool
    {
        return $this->exports->claim($row);
    }

    public function exportExecutable(string $type, ?int $tenantId, ?int $vendorId, string $actorType, int $actorId): bool
    {
        try {
            if (! in_array($actorType, self::GUARDS, true) || ! isset($this->generators[$type])) {
                return false;
            }
            $actor = Auth::guard($actorType)->getProvider()->retrieveById($actorId);
            if (! $actor || ($actor->is_active !== null && ! (bool) $actor->is_active) || (bool) $actor->blocked
                || $actor->deleted_by_user_at !== null || ! $actor->hasPermission('reports.export')) {
                return false;
            }
            if ($actorType === 'tenant-api') {
                return ! $actor->branch_access_restricted && $tenantId !== null && (int) $actor->tenant_id === $tenantId && $this->tenants->exists($tenantId);
            }
            if ($actorType === 'vendor-api') {
                return $tenantId !== null && $vendorId !== null
                    && (int) $actor->vendor_id === $vendorId
                    && $this->vendors->vendorActive($vendorId) && $this->vendors->isApproved($tenantId, $vendorId);
            }
            if ($tenantId !== null && ! $this->tenants->exists($tenantId)) {
                return false;
            }

            return $vendorId === null || $this->vendors->vendorExists($vendorId);
        } catch (\Throwable) {
            return false;
        }
    }

    public function completeExportRun(ReportExportFile $row, int $attempt, string $tempPath, ?int $definitionVersion): bool
    {
        // Atomic publication under a current-claim row lock: verify this exact
        // unexpired attempt still owns the run, only then move its attempt-owned
        // staging file into the pinned artifact, and mark it ready inside the
        // same transaction — readers never see ready without the published file.
        $finalPath = $this->artifactPath($row->public_id);
        $published = DB::transaction(function () use ($row, $attempt, $tempPath, $finalPath, $definitionVersion): bool {
            $lease = $this->exports->leaseForPublication($row->public_id);
            if ($lease === null || (int) $lease->status !== CohortWorkStatus::PROCESSING->value
                || (int) $lease->attempts !== $attempt || $lease->expires_at->isPast()) {
                return false;
            }
            if (! Storage::disk('local')->move($tempPath, $finalPath)) {
                throw new \RuntimeException('Private report publication failed.');
            }

            return $this->exports->markReady($row->public_id, $attempt, $finalPath, $definitionVersion);
        });
        if (! $published) {
            // A superseded or failed attempt removes only its own staging file.
            Storage::disk('local')->delete($tempPath);
        }

        return $published;
    }

    public function revokeExportRun(?ReportExportFile $row, int $attempt): void
    {
        if ($row !== null) {
            $this->exports->markFailed($row->public_id, $attempt, ExportAccessRevokedException::class, 'access_revoked');
        }
    }

    public function failExportRun(string $jobId, \Throwable $exception, ?int $attempt): void
    {
        if ($attempt === null) {
            return;
        }
        $reason = $exception instanceof ProfitDefinitionUnavailableException ? $exception->reason : null;
        $this->exports->markFailed($jobId, $attempt, $exception::class, $reason);
    }

    public function repairExports(): void
    {
        $disk = Storage::disk('local');
        // One bounded listing per pass: abandoned attempt-owned staging files
        // are discovered by their public-id prefix alongside the canonical file.
        $staging = null;
        foreach ($this->exports->expiredFiles() as $row) {
            try {
                // The cursor — not the stored path — decides eligibility, so an
                // interrupted write that left a null path is still swept: the
                // pinned artifact names are derived from the UUID public id.
                $paths = [$this->artifactPath($row->public_id)];
                $staging ??= collect($disk->files('reports'))
                    ->filter(fn (string $file): bool => str_ends_with($file, '.json.part'))
                    ->all();
                foreach ($staging as $file) {
                    if (str_starts_with(basename($file), $row->public_id.'-')) {
                        $paths[] = $file;
                    }
                }
                $handled = true;
                foreach ($paths as $path) {
                    if ($disk->exists($path) && ! $disk->delete($path)) {
                        $handled = false;
                    }
                }
                if ($handled) {
                    $this->exports->markCleaned((int) $row->id);
                }
            } catch (\Throwable) {
                continue;
            }
        }
        $this->exports->failStaleProcessing(30);
        $this->redispatchLost();
    }

    /**
     * Requeue durable exports whose broker dispatch was lost. Scope, actor and
     * expiry stay frozen in the row; each re-dispatch re-runs the full
     * execution-time access re-check before any artifact is written.
     */
    private function redispatchLost(): void
    {
        foreach ($this->exports->lostQueued(30) as $row) {
            try {
                $granularity = ReportGranularity::from((int) $row->period_granularity)->wireName();
                $actorType = CohortActorType::from((int) $row->actor_type)->guard();
                if ($row->tenant_id === null) {
                    ExportReportJob::dispatch($row->public_id, $row->report_type, $row->vendor_id, $granularity, $row->period_start->format('Y-m-d'), $row->period_end->format('Y-m-d'), $actorType, (int) $row->actor_id)->onQueue('exports');
                } else {
                    ExportTenantReportJob::dispatch($row->public_id, $row->report_type, (int) $row->tenant_id, $row->vendor_id, $granularity, $row->period_start->format('Y-m-d'), $row->period_end->format('Y-m-d'), $actorType, (int) $row->actor_id)->onQueue('exports');
                }
            } catch (\Throwable) {
                continue;
            }
        }
    }

    /**
     * Request-scoped durable read: current identity and permission first, then
     * the row independently bound to the public id, the enqueuing actor and the
     * original tenant/vendor scope, then the exact expiry and the resolvability
     * of the stored scope. Wrong resource, tenant or actor is a 404.
     */
    private function resolveAccessibleExport(string $jobId, string $actorType, int $actorId): ?ReportExportFile
    {
        abort_unless(in_array($actorType, self::GUARDS, true), 404);
        $this->assertCurrentActor($actorType, $actorId);
        $actor = Auth::guard($actorType)->getProvider()->retrieveById($actorId);
        [$contextTenantId, $contextVendorId] = $this->requestContext($actorType, $actor);
        $row = $this->exports->byPublicIdForActor($jobId, CohortActorType::fromGuard($actorType)->value, $actorId, $contextTenantId, $contextVendorId);
        if ($row === null || ! $row->expires_at->isFuture()) {
            return null;
        }
        $this->assertStoredScopeResolvable($row);

        return $row;
    }

    /** Current identity and permission re-check against the live actor record. */
    private function assertCurrentActor(string $guard, int $id): void
    {
        $actor = Auth::guard($guard)->getProvider()->retrieveById($id);
        abort_unless($actor && ($actor->is_active === null || (bool) $actor->is_active) && ! (bool) $actor->blocked && $actor->deleted_by_user_at === null && $actor->hasPermission('reports.export'), 404);
        abort_if($guard === 'tenant-api' && ($actor->branch_access_restricted || (int) $actor->tenant_id !== (int) $this->context->id()), 404);
        abort_if($guard === 'vendor-api' && ((int) $actor->vendor_id !== (int) Auth::guard($guard)->user()->vendor_id || ! $this->vendors->isApproved((int) $this->context->id(), (int) $actor->vendor_id)), 404);
    }

    /**
     * The request's resolved scope pair for the row predicate. Central admin
     * has no workspace: null/null matches any stored scope, which is then bound
     * by assertStoredScopeResolvable() — a stored explicit tenant filter is
     * never silently widened to platform-global.
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function requestContext(string $actorType, object $actor): array
    {
        if ($actorType === 'admin-api') {
            return [null, null];
        }
        $tenantId = $this->context->id();
        abort_if($tenantId === null, 404);

        return [$tenantId, $actorType === 'vendor-api' ? (int) $actor->vendor_id : null];
    }

    /** The stored scope must still be resolvable through the owning modules. */
    private function assertStoredScopeResolvable(ReportExportFile $row): void
    {
        if ($row->tenant_id !== null && ! $this->tenants->exists((int) $row->tenant_id)) {
            abort(404);
        }
        if ($row->vendor_id === null) {
            return;
        }
        if ($row->tenant_id === null) {
            // Valid existing global vendor identities remain global.
            abort_unless($this->vendors->vendorExists((int) $row->vendor_id), 404);

            return;
        }
        abort_unless($this->vendors->isApproved((int) $row->tenant_id, (int) $row->vendor_id), 404);
    }

    private function durableStatus(ReportExportFile $row, string $actorType, int $actorId): array
    {
        $status = CohortWorkStatus::from((int) $row->status)->wireName();
        if ($status === 'ready' && $row->report_type === 'profit' && (int) ($row->definition_version ?? 0) !== ProfitReport::DEFINITION_VERSION) {
            return ['status' => 'failed', 'reason' => 'definition_changed', 'actor_type' => $actorType, 'actor_id' => $actorId];
        }
        $payload = ['status' => $status, 'actor_type' => $actorType, 'actor_id' => $actorId, 'report_type' => $row->report_type];
        if ($status === 'ready') {
            if ($row->report_type === 'profit') {
                $payload['definition_version'] = (int) $row->definition_version;
            }
            $payload['expires_at'] = $row->expires_at->toIso8601String();
        } else {
            $payload['definition_version'] = null;
            if ($status === 'failed' && $row->failure_reason !== null) {
                $payload['reason'] = $row->failure_reason;
            }
        }

        return $payload;
    }

    /**
     * Pre-durable cache-only exports: the cache records the owning actor but
     * not the workspace scope, so only platform-admin downloads are provable.
     * Scoped legacy entries stay unavailable rather than guessed; their owners
     * re-request and receive a fully scope-bound durable export.
     */
    private function legacyDownload(string $jobId, string $actorType, int $actorId): ReportExportDownload
    {
        abort_unless($actorType === 'admin-api', 404);
        $status = Cache::get(self::cacheKey($jobId));
        abort_unless(is_array($status) && ($status['actor_type'] ?? null) === $actorType && (int) ($status['actor_id'] ?? 0) === $actorId, 404);
        abort_unless(($status['status'] ?? null) === 'ready', 404);
        try {
            $expiresAt = isset($status['expires_at']) ? CarbonImmutable::parse((string) $status['expires_at']) : null;
        } catch (\Throwable) {
            abort(404);
        }
        abort_unless($expiresAt !== null && $expiresAt->isFuture(), 404);
        $profitVersion = ($status['report_type'] ?? null) === 'profit' ? ($status['definition_version'] ?? null)
            : (! isset($status['report_type']) ? app(ProfitSnapshotRefreshRepositoryInterface::class)->artifactProfitVersion($jobId) : false);
        abort_unless(! ((($status['report_type'] ?? null) === 'profit' || $profitVersion !== false)) || $profitVersion === ProfitReport::DEFINITION_VERSION, 404);
        $this->assertCurrentActor($actorType, $actorId);
        $path = $this->artifactPath($jobId);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return new ReportExportDownload($this->safeArtifactLocation($path), $this->attachmentName((string) ($status['report_type'] ?? '')));
    }

    /**
     * Artifact paths are derived from the UUID public id only; a stored path is
     * compared, never executed. Every existing segment of the private location
     * must be a real directory (no symlink escapes) and the canonical file must
     * stay inside the private disk root.
     */
    private function safeArtifactLocation(string $path): string
    {
        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        abort_unless(is_string($root) && $root !== '', 404);
        $absolute = $disk->path($path);
        $directory = str_replace('\\', '/', dirname($path));
        $walk = '';
        foreach (explode('/', $directory) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            $walk = $walk === '' ? $segment : $walk.'/'.$segment;
            $candidate = $disk->path($walk);
            if (file_exists($candidate) && is_link($candidate)) {
                abort(404);
            }
        }
        $canonicalFile = realpath($absolute);
        $canonicalRoot = realpath(dirname($absolute));
        abort_unless(is_string($canonicalFile) && is_string($canonicalRoot) && Str::startsWith($canonicalFile, $canonicalRoot.DIRECTORY_SEPARATOR) && Str::startsWith($canonicalRoot, $root.DIRECTORY_SEPARATOR), 404);

        return $absolute;
    }

    private function artifactPath(string $publicId): string
    {
        return 'reports/'.$publicId.'.json';
    }

    private function attachmentName(string $reportType): string
    {
        return preg_match('/^[a-z0-9-]{1,64}$/', $reportType) === 1 ? $reportType.'.json' : 'report.json';
    }

    private function generator(string $type): ReportGeneratorInterface
    {
        if (! isset($this->generators[$type])) {
            throw new ReportUnavailableException($type);
        }

        return $this->generators[$type];
    }

    private function storageType(string $type, ?int $vendorId): string
    {
        return $vendorId === null ? $type : "vendor_{$vendorId}_{$type}";
    }

    public static function cacheKey(string $jobId): string
    {
        return "reports:export:{$jobId}";
    }
}

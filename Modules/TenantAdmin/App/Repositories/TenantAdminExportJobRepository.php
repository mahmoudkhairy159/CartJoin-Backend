<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\TenantAdmin\App\Contracts\TenantAdminExportJobRepositoryInterface;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobType;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;

final class TenantAdminExportJobRepository extends CustomBaseRepository implements TenantAdminExportJobRepositoryInterface
{
    public function model(): string
    {
        return TenantAdminExportJob::class;
    }

    public function enqueue(array $attributes): TenantAdminExportJob
    {
        $job = new TenantAdminExportJob($attributes);
        if ($job->requester_id < 1 || ! in_array($job->requester_guard, ['admin-api', 'tenant-api'], true)
            || ($job->requester_guard === 'tenant-api' && $job->tenant_id < 1)) {
            throw new \RuntimeException('Missing tenant staff job requester.');
        }
        $this->persist($job);

        return $job;
    }

    public function findOwned(string $publicId, ?int $requesterId, string $guard, ?int $tenantId): ?TenantAdminExportJob
    {
        if ($requesterId < 1 || ! in_array($guard, ['admin-api', 'tenant-api'], true)
            || ($guard === 'tenant-api' && $tenantId < 1)) {
            return null;
        }

        return TenantAdminExportJob::query()->where('public_id', $publicId)
            ->where('requester_guard', $guard)->where('requester_id', $requesterId)
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))->first();
    }

    public function lockRunnable(string $publicId, TenantAdminExportJobType $type): ?TenantAdminExportJob
    {
        return $this->runnable($publicId, $type)->lockForUpdate()->first();
    }

    public function persist(TenantAdminExportJob $job, array $changes = []): void
    {
        if (! $job->fill($changes)->save()) {
            throw new \RuntimeException('Tenant staff export job was not saved.');
        }
    }

    public function failRunnable(string $publicId, TenantAdminExportJobType $type): void
    {
        $this->runnable($publicId, $type)->update([
            'status' => TenantAdminExportJobStatus::FAILED->value,
            'failure_code' => 'job_failed_permanently',
            'error_message' => null,
        ]);
    }

    public function eligibleRequester(int $tenantId, int $requesterId): ?TenantAdmin
    {
        return TenantAdmin::query()->where('tenant_id', $tenantId)->eligible()->where('branch_access_restricted', 0)
            ->whereHas('tenant', fn ($tenant) => $tenant->where('is_active', 1))
            ->with(['role' => fn ($role) => $role->where('tenant_id', $tenantId)])->find($requesterId);
    }

    private function runnable(string $publicId, TenantAdminExportJobType $type): Builder
    {
        return TenantAdminExportJob::query()->where('public_id', $publicId)->where('type', $type->value)
            ->whereIn('status', [TenantAdminExportJobStatus::QUEUED->value, TenantAdminExportJobStatus::PROCESSING->value]);
    }
}

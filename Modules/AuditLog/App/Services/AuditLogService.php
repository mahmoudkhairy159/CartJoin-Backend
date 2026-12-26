<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\AuditLog\App\Contracts\AuditLogRepositoryInterface;

final class AuditLogService implements AuditLogServiceInterface
{
    public function __construct(private readonly AuditLogRepositoryInterface $repository) {}

    public function record(string $event, Model $model, array $properties = [], ?Model $actor = null): void
    {
        try {
            $logger = activity('audit');
            $logger->event($event)->performedOn($model)->withProperties($properties);
            if ($actor !== null) {
                $logger->causedBy($actor);
            }
            $logger->log($event);
        } catch (\Throwable $exception) {
            Log::error('Audit log dispatch failed.', [
                'event' => $event,
                'subject' => $model::class,
                'subject_id' => $model->getKey(),
                'exception_type' => $exception::class,
            ]);
        }
    }

    public function listForAdmin(array $filters = []): Builder
    {
        return $this->repository->getAllForAdmin($filters);
    }

    public function recordTransactional(?int $tenantId, string $event, Model $subject, array $properties = [], ?Model $actor = null): void
    {
        $this->repository->recordTransactional($tenantId, $event, $subject, $properties, $actor);
    }

    public function findForAdmin(int|string $id): ?Model
    {
        return $this->repository->findForAdmin($id);
    }

    public function listForTenant(int $tenantId, array $filters = []): Builder
    {
        return $this->repository->getAllForTenant($tenantId, $filters);
    }

    public function findForTenant(int $tenantId, int|string $id): ?Model
    {
        return $this->repository->findForTenant($tenantId, $id);
    }

    public function pageForAdmin(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->listForAdmin($filters)->paginate(ApiPagination::limit($perPage), page: $page);
    }

    public function pageForTenant(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->listForTenant($tenantId, $filters)->paginate(ApiPagination::limit($perPage), page: $page);
    }

    public function adminExportIds(array $filters): Collection
    {
        return $this->listForAdmin($filters)->limit(self::EXPORT_LIMIT + 1)->pluck('id');
    }

    public function tenantExportRows(int $tenantId, array $filters): Collection
    {
        return $this->listForTenant($tenantId, $filters)->limit(self::EXPORT_LIMIT + 1)->get();
    }
}

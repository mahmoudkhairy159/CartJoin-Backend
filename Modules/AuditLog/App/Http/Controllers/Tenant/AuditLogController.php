<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\AuditLog\App\Http\Requests\Tenant\ExportAuditLogsRequest;
use Modules\AuditLog\App\Http\Requests\Tenant\ListAuditLogsRequest;
use Modules\AuditLog\App\resources\AuditLogCollection;
use Modules\AuditLog\App\resources\AuditLogResource;

final class AuditLogController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly AuditLogServiceInterface $service)
    {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:audit-logs.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:audit-logs.export')->only('export');
    }

    public function index(ListAuditLogsRequest $request): JsonResponse
    {
        $tenantId = $this->tenantId();
        $page = $this->service->pageForTenant(
            $tenantId,
            $request->filters(),
            $request->integer('per_page', 15),
            $request->integer('page', 1),
        );

        return $this->successResponse(new AuditLogCollection($page));
    }

    public function show(string $id): JsonResponse
    {
        $log = $this->service->findForTenant($this->tenantId(), $id);
        if ($log === null) {
            return $this->errorResponse([], __('auditlog::app.not-found'), 404);
        }

        return $this->successResponse(new AuditLogResource($log));
    }

    public function export(ExportAuditLogsRequest $request): JsonResponse
    {
        $tenantId = $this->tenantId();
        $rows = $this->service->tenantExportRows($tenantId, $request->filters());
        if ($rows->count() > AuditLogServiceInterface::EXPORT_LIMIT) {
            return $this->errorResponse([], __('auditlog::app.export-too-large'), 422);
        }

        $actor = $request->user('tenant-api');
        $this->service->recordTransactional($tenantId, 'audit-log.exported', $actor, ['row_count' => $rows->count()], $actor);

        return $this->successResponse(AuditLogResource::collection($rows));
    }

    private function tenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();
        abort_if($tenantId === null, 404);

        return $tenantId;
    }
}

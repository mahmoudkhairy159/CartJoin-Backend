<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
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

    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $page = $this->service->listForTenant($tenantId, $request->except(['tenant_id']));

        return $this->successResponse(new AuditLogCollection($page->paginate(ApiPagination::limit((int) $request->integer('per_page', 15)))));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $log = $this->service->findForTenant($this->tenantId($request), $id);
        if ($log === null) {
            return $this->errorResponse([], __('auditlog::app.not-found'), 404);
        }

        return $this->successResponse(new AuditLogResource($log));
    }

    public function export(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $rows = $this->service->listForTenant(
            $tenantId,
            $request->except(['tenant_id'])
        )->without(['subject', 'causer'])->limit(10001)->get();
        if ($rows->count() > 10000) {
            return $this->errorResponse([], __('auditlog::app.export-too-large'), 422);
        }

        $actor = $request->user('tenant-api');
        $this->service->recordTransactional($tenantId, 'audit-log.exported', $actor, ['row_count' => $rows->count()], $actor);

        return $this->successResponse(AuditLogResource::collection($rows));
    }

    private function tenantId(Request $request): int
    {
        $tenantId = app(TenantContextInterface::class)->id();
        abort_if($tenantId === null, 404);

        return $tenantId;
    }
}

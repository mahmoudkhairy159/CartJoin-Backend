<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\AuditLog\App\Exports\AuditLogsExport;
use Modules\AuditLog\App\resources\AuditLogCollection;
use Modules\AuditLog\App\resources\AuditLogResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class AuditLogController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly AuditLogServiceInterface $service)
    {
        $this->middleware('auth:admin-api');
        $this->middleware('permission:audit-logs.show')->only(['index', 'show']);
        $this->middleware('permission:audit-logs.export')->only('export');
    }

    public function index(Request $request): JsonResponse
    {
        $page = $this->service->listForAdmin($this->filters($request));

        return $this->successResponse(new AuditLogCollection($page->paginate(ApiPagination::limit((int) $request->integer('per_page', 15)))));
    }

    public function show(string $id): JsonResponse
    {
        $log = $this->service->findForAdmin($id);
        if ($log === null) {
            return $this->errorResponse([], __('auditlog::app.not-found'), 404);
        }

        return $this->successResponse(new AuditLogResource($log));
    }

    public function export(Request $request): JsonResponse|BinaryFileResponse
    {
        $filters = $this->filters($request);
        $ids = $this->service->listForAdmin($filters)->limit(10001)->pluck('id');
        if ($ids->count() > 10000) {
            return $this->errorResponse([], __('auditlog::app.export-too-large'), 422);
        }

        if ($ids->isEmpty()) {
            return $this->errorResponse([], __('auditlog::app.export-empty'), 400);
        }

        $fileName = 'audit_logs_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

        $response = Excel::download(new AuditLogsExport(['_snapshot_ids' => $ids->all()]), $fileName, \Maatwebsite\Excel\Excel::XLSX, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
        $actor = $request->user('admin-api');
        $this->service->recordTransactional(null, 'audit-log.exported', $actor, ['row_count' => $ids->count()], $actor);

        return $response;
    }

    private function filters(Request $request): array
    {
        $filters = $request->only(['search', 'event', 'subjectType', 'subjectId', 'causerType', 'causerId', 'dateRange', 'tenantId']);
        if (! isset($filters['tenantId']) && $request->filled('tenant_id')) {
            $filters['tenantId'] = $request->integer('tenant_id');
        }

        return $filters;
    }
}

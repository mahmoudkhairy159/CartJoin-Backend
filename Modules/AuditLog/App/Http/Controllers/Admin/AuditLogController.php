<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
        $this->middleware('auth:admin-api');
        $this->middleware('permission:audit-logs.show')->only(['index', 'show']);
        $this->middleware('permission:audit-logs.export')->only('export');
    }

    public function index(Request $request): JsonResponse
    {
        $page = $this->service->listForAdmin($request->except(['tenant_id']));

        return $this->successResponse(new AuditLogCollection($page->paginate((int) $request->integer('per_page', 15))));
    }

    public function show(string $id): JsonResponse
    {
        $log = $this->service->findForAdmin($id);
        if ($log === null) {
            return $this->errorResponse([], __('auditlog::app.not-found'), 404);
        }

        return $this->successResponse(new AuditLogResource($log));
    }

    public function export(Request $request): JsonResponse
    {
        $rows = $this->service->listForAdmin($request->except(['tenant_id']))->limit(10000)->get();

        return $this->successResponse(AuditLogResource::collection($rows));
    }
}

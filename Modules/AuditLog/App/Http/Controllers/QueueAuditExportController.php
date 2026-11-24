<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Modules\AuditLog\App\Http\Requests\QueueAuditExportRequest;
use Modules\Reports\App\Contracts\ReportServiceInterface;

final class QueueAuditExportController extends Controller
{
    use ApiResponseTrait;

    public function __invoke(QueueAuditExportRequest $request, ReportServiceInterface $reports, TenantContextInterface $context): JsonResponse
    {
        $guard = $request->route('audit_export_guard');
        $tenant = $guard === 'tenant-api' ? $context->id() : $request->validated('tenantId');
        $tenantId = $tenant === null ? null : (int) $tenant;
        abort_if($guard === 'tenant-api' && ($tenantId === null || ($request->filled('tenantId') && $request->integer('tenantId') !== $tenantId)), 404);
        $actorId = (int) $request->user($guard)->getAuthIdentifier();
        abort_unless($reports->exportExecutable('audit-log', $tenantId, null, $guard, $actorId), 404);

        $from = CarbonImmutable::parse($request->validated('from'), 'UTC');
        $to = CarbonImmutable::parse($request->validated('to'), 'UTC');
        abort_if($from->diffInDays($to) > 31, 422, __('auditlog::app.export-too-large'));
        $id = $reports->export('audit-log', $tenantId, null, 'daily', $from->toDateString(), $to->toDateString(), $guard, $actorId,
            filters: $request->safe()->except(['from', 'to', 'tenantId']));

        return $this->successResponse(['job_id' => $id], statusCode: 202)->header('Cache-Control', 'private, no-store');
    }
}

<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reports\App\Contracts\ReportServiceInterface;

final class ReportExportOperationController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly ReportServiceInterface $reports) {}

    public function index(Request $request): JsonResponse
    {
        $guard = $request->route('operation_guard');

        $status = $request->query('status');
        abort_if($status !== null && ! in_array($status, ['queued', 'processing', 'ready', 'failed', 'cancelling', 'cancelled', 'expired'], true), 422);

        return $this->successResponse($this->reports->exportOperations($guard, (int) $request->user($guard)->getAuthIdentifier(), $status))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $guard = $request->route('operation_guard');

        return $this->successResponse($this->reports->exportOperation($id, $guard, (int) $request->user($guard)->getAuthIdentifier()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function act(Request $request, string $id, string $action): JsonResponse
    {
        $guard = $request->route('operation_guard');

        return $this->successResponse($this->reports->actOnExport($id, $guard, (int) $request->user($guard)->getAuthIdentifier(), $action));
    }
}

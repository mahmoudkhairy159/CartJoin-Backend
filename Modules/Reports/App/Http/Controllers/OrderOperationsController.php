<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Reports\App\Contracts\OrderOperationsReportServiceInterface;
use Modules\Reports\App\Http\Requests\OrderOperationsRequest;
use Modules\Reports\App\Http\Requests\SnapshotScopeRequest;
use Modules\Reports\App\Http\Resources\OrderOperationsResource;

final class OrderOperationsController extends Controller
{
    use ApiResponseTrait;

    public function show(OrderOperationsRequest $request, OrderOperationsReportServiceInterface $service)
    {
        [$tenant, $vendor] = $request->scope();

        return $this->respond($request, $service->read($tenant, $vendor, $request->period()));
    }

    public function generate(OrderOperationsRequest $request, OrderOperationsReportServiceInterface $service)
    {
        [$tenant, $vendor, $guard] = $request->scope();

        return $this->respond($request, $service->generate($tenant, $vendor, $guard, (int) Auth::guard($guard)->id(), $request->period()), 202);
    }

    public function status(SnapshotScopeRequest $request, OrderOperationsReportServiceInterface $service, string $id)
    {
        [$tenant, $vendor] = $request->scope();

        return $this->respond($request, $service->status($tenant, $vendor, $id));
    }

    public function export(OrderOperationsRequest $request, OrderOperationsReportServiceInterface $service)
    {
        [$tenant, $vendor, $guard] = $request->scope();

        return $this->respond($request, $service->export($tenant, $vendor, $guard, (int) Auth::guard($guard)->id(), $request->period()), 202);
    }

    public function exportStatus(SnapshotScopeRequest $request, OrderOperationsReportServiceInterface $service, string $id)
    {
        [$tenant, $vendor, $guard] = $request->scope();

        return $this->respond($request, $service->exportStatus($tenant, $vendor, $guard, (int) Auth::guard($guard)->id(), $id));
    }

    public function download(SnapshotScopeRequest $request, OrderOperationsReportServiceInterface $service, string $id)
    {
        [$tenant, $vendor, $guard] = $request->scope();

        return response()->download($service->download($tenant, $vendor, $guard, (int) Auth::guard($guard)->id(), $id),
            'order-operations.json', ['Cache-Control' => 'private, no-store'])->setPrivate();
    }

    private function respond(Request $request, array $data, int $status = 200)
    {
        return $this->successResponse((new OrderOperationsResource($data))->resolve($request), statusCode: $status);
    }
}

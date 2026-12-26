<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers;

use App\Traits\ApiResponseTrait;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Http\Requests\CustomerCohortRequest;
use Modules\Reports\App\Http\Requests\SnapshotScopeRequest;

final class CustomerCohortController extends Controller
{
    use ApiResponseTrait;

    public function show(CustomerCohortRequest $request, CohortReportServiceInterface $service)
    {
        [$tenant,$vendor] = $request->scope();

        return $this->successResponse($service->read($tenant, $vendor, $request->period()));
    }

    public function generate(CustomerCohortRequest $request, CohortReportServiceInterface $service)
    {
        [$tenant,$vendor,$guard] = $request->scope();

        return $this->successResponse($service->generate($tenant, $vendor, $guard, (int) Auth::guard($guard)->id(), $request->period()), statusCode: 202);
    }

    public function status(SnapshotScopeRequest $request, CohortReportServiceInterface $service, string $id)
    {
        [$tenant,$vendor] = $request->scope();

        return $this->successResponse($service->status($tenant, $vendor, $id));
    }

    public function export(CustomerCohortRequest $request, CohortReportServiceInterface $service)
    {
        [$tenant,$vendor,$guard] = $request->scope();

        return $this->successResponse($service->export($tenant, $vendor, $guard, (int) Auth::guard($guard)->id(), $request->period()), statusCode: 202);
    }
}

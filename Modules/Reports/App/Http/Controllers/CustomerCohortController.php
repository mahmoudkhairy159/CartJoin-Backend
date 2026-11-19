<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Http\Requests\CustomerCohortRequest;

final class CustomerCohortController extends Controller
{
    use ApiResponseTrait;

    public function show(CustomerCohortRequest $request, CohortReportServiceInterface $service)
    {
        [$tenant,$vendor] = $this->scope($request);

        return $this->successResponse($service->read($tenant, $vendor, $request->validated()));
    }

    public function generate(CustomerCohortRequest $request, CohortReportServiceInterface $service)
    {
        [$tenant,$vendor,$guard] = $this->scope($request);

        return $this->successResponse($service->generate($tenant, $vendor, $guard, (int) Auth::guard($guard)->id(), $request->validated()), statusCode: 202);
    }

    public function status(Request $request, CohortReportServiceInterface $service, string $id)
    {
        [$tenant,$vendor] = $this->scope($request);

        return $this->successResponse($service->status($tenant, $vendor, $id));
    }

    public function export(CustomerCohortRequest $request, CohortReportServiceInterface $service)
    {
        [$tenant,$vendor,$guard] = $this->scope($request);

        return $this->successResponse($service->export($tenant, $vendor, $guard, (int) Auth::guard($guard)->id(), $request->validated()), statusCode: 202);
    }

    public function download(Request $request, CohortReportServiceInterface $service, string $jobId)
    {
        $guard = (string) $request->route('cohort_guard');

        return response()->download($service->download($jobId, $guard, (int) Auth::guard($guard)->id()), 'customer-cohorts.json', ['Cache-Control' => 'private, no-store'])->setPrivate();
    }

    private function scope(Request $request): array
    {
        $guard = (string) $request->route('cohort_guard');
        if ($guard === 'admin-api') {
            $tenant = $request->query('tenantId');
            abort_if($tenant !== null && (! ctype_digit((string) $tenant) || (int) $tenant < 1), 422);

            return [$tenant === null ? null : (int) $tenant, null, $guard];
        }
        $tenant = (int) app(TenantContextInterface::class)->id();
        abort_if($tenant < 1, 404);

        return [$tenant, $guard === 'vendor-api' ? (int) Auth::guard($guard)->user()->vendor_id : null, $guard];
    }
}

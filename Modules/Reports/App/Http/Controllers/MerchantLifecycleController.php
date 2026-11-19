<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Reports\App\Contracts\MerchantLifecycleReportServiceInterface;
use Modules\Reports\App\Http\Requests\MerchantLifecycleRequest;
use Modules\Reports\App\Http\Resources\MerchantLifecycleResource;

final class MerchantLifecycleController extends Controller
{
    use ApiResponseTrait;

    public function show(MerchantLifecycleRequest $request, MerchantLifecycleReportServiceInterface $service)
    {
        [$tenant, $vendor] = $this->scope($request);

        return $this->respond($request, $service->read($tenant, $vendor, $request->validated()));
    }

    public function generate(MerchantLifecycleRequest $request, MerchantLifecycleReportServiceInterface $service)
    {
        [$tenant, $vendor, $guard] = $this->scope($request);

        return $this->respond($request, $service->generate($tenant, $vendor, $guard, (int) Auth::guard($guard)->id(), $request->validated()), 202);
    }

    public function status(Request $request, MerchantLifecycleReportServiceInterface $service, string $id)
    {
        [$tenant, $vendor] = $this->scope($request);

        return $this->respond($request, $service->status($tenant, $vendor, $id));
    }

    public function export(MerchantLifecycleRequest $request, MerchantLifecycleReportServiceInterface $service)
    {
        [$tenant, $vendor, $guard] = $this->scope($request);

        return $this->respond($request, $service->export($tenant, $vendor, $guard, (int) Auth::guard($guard)->id(), $request->validated()), 202);
    }

    public function exportStatus(Request $request, MerchantLifecycleReportServiceInterface $service, string $id)
    {
        [$tenant, $vendor, $guard] = $this->scope($request);

        return $this->respond($request, $service->exportStatus($tenant, $vendor, $guard, (int) Auth::guard($guard)->id(), $id));
    }

    public function download(Request $request, MerchantLifecycleReportServiceInterface $service, string $id)
    {
        [$tenant, $vendor, $guard] = $this->scope($request);

        return response()->download($service->download($tenant, $vendor, $guard, (int) Auth::guard($guard)->id(), $id),
            'merchant-lifecycle.json', ['Cache-Control' => 'private, no-store'])->setPrivate();
    }

    private function respond(Request $request, array $data, int $status = 200)
    {
        return $this->successResponse((new MerchantLifecycleResource($data))->resolve($request), statusCode: $status);
    }

    private function scope(Request $request): array
    {
        $guard = (string) $request->route('lifecycle_guard');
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

<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\User;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Seo\App\Services\SeoRedirectDiagnostics;
use Modules\Seo\App\Services\StorefrontRedirectResolver;
use Modules\Seo\App\Support\RedirectUrl;
use Modules\Seo\App\Support\SeoTenantResolver;

final class SeoRedirectResolveController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly SeoTenantResolver $tenants,
        private readonly StorefrontRedirectResolver $redirects,
        private readonly SeoRedirectDiagnostics $diagnostics,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $tenantId = $this->tenants->resolve($request);
        $path = $request->query('path');
        $result = match (true) {
            $tenantId === null => $this->errorResponse(message: __('seo::app.errors.not-found'), statusCode: 404),
            ! is_string($path) || strlen($path) > 8192 || RedirectUrl::relative($path) === null =>
                $this->errorResponse(message: __('seo::app.errors.invalid-redirect-source'), statusCode: 422),
            default => $this->respond($tenantId, $path, $request->boolean('record_miss')),
        };

        $this->tenants->cacheByHost($request, $result);
        $result->setVary('Accept-Language', false);

        return $result->header('Cache-Control', 'private, no-store');
    }

    private function respond(int $tenantId, string $path, bool $recordMiss): JsonResponse
    {
        $redirect = $this->redirects->resolve($tenantId, $path, track: true);
        if ($redirect === null) {
            if ($recordMiss) {
                rescue(fn () => $this->diagnostics->recordMiss($tenantId, $path));
            }

            return $this->errorResponse(message: __('seo::app.errors.not-found'), statusCode: 404);
        }
        if ($redirect['status'] === 410) {
            return $this->errorResponse(message: __('seo::app.public.page-retired'), statusCode: 410);
        }

        return $this->successResponse($redirect);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\User;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Seo\App\Contracts\SeoRedirectDiagnosticsInterface;
use Modules\Seo\App\Contracts\StorefrontRedirectResolverInterface;
use Modules\Seo\App\Http\Requests\User\ResolveRedirectRequest;

final class SeoRedirectResolveController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly StorefrontRedirectResolverInterface $redirects,
        private readonly SeoRedirectDiagnosticsInterface $diagnostics,
    ) {}

    public function __invoke(ResolveRedirectRequest $request): JsonResponse
    {
        return $request->privateResponse($this->respond(
            $request->storeId(), $request->validated('path'), (bool) $request->validated('record_miss', false),
        ));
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

<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Http\Requests\Admin\ListMetaRequest;
use Modules\Seo\App\Http\Requests\Admin\ListRedirectsRequest;
use Modules\Seo\App\Http\Resources\Admin\Seo\SeoMetaResource;
use Modules\Seo\App\Http\Resources\Admin\Seo\SeoRedirectCollection;
use Modules\Seo\App\Http\Resources\Admin\Seo\SeoRedirectResource;

/**
 * Platform-admin read-only cross-tenant oversight. No mutations — the
 * tenant owns writes per the doc's actor description.
 */
class SeoController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SeoServiceInterface $seoService,
    ) {
        Auth::setDefaultDriver('admin-api');

        $this->middleware('auth:admin-api');
        $this->middleware('permission:seo.redirects.show')->only(['redirectIndex', 'redirectShow']);
        $this->middleware('permission:seo.meta.show')->only(['metaIndex']);
    }

    public function redirectIndex(ListRedirectsRequest $request): JsonResponse
    {
        $paginator = $this->seoService->listRedirectsGlobal(
            $request->filters(),
            (int) $request->validated('per_page', 15),
        );

        return $this->successResponse(
            new SeoRedirectCollection($paginator),
            __('seo::app.redirects.list-retrieved'),
        );
    }

    public function redirectShow(int $redirect): JsonResponse
    {
        $found = $this->seoService->findRedirectGlobal($redirect);

        if ($found === null) {
            abort(404, __('seo::app.errors.not-found'));
        }

        return $this->successResponse(
            new SeoRedirectResource($found),
            __('seo::app.redirects.retrieved'),
        );
    }

    public function metaIndex(ListMetaRequest $request): JsonResponse
    {
        $paginator = $this->seoService->listMetaGlobal(
            $request->filters(),
            (int) $request->validated('per_page', 15),
        );

        return $this->successResponse(
            SeoMetaResource::collection($paginator),
            __('seo::app.meta.list-retrieved'),
        );
    }
}

<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Faqs\App\Contracts\FaqCategoryServiceInterface;
use Modules\Faqs\App\Http\Requests\FaqSearchRequest;
use Modules\Faqs\App\resources\Vendor\FaqCategory\FaqCategoryCollection;
use Modules\Faqs\App\resources\Vendor\FaqCategory\FaqCategoryResource;

class FaqCategoryController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected FaqCategoryServiceInterface $faqCategoryService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:faq-categories.show'])->only(['index', 'show']);
    }

    /**
     * Lazily resolve the tenant_id from the middleware-merged request value.
     *
     * The shared ResolveVendorTenantMiddleware (from Modules/Vendor) reads
     * X-Tenant-ID, validates an approved tenant_vendors row, and merges
     * the resolved tenant_id into the request via $request->merge().
     * We read it here, never in the constructor — Laravel instantiates
     * controllers once for middleware gathering before the pipeline runs,
     * so a constructor-captured value would always be null.
     */
    protected function tenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    public function index(FaqSearchRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $data = $this->faqCategoryService->publicList(
                $tenantId,
                (int) $request->validated('per_page', config('app.pagination.per_page')),
                ['search' => $request->validated('search')],
            );

            return $this->successResponse(new FaqCategoryCollection($data));
        } catch (\Exception $e) {
            Log::error('FaqCategory vendor index error: '.$e->getMessage());

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse([], __('faqs::app.faq-categories.not-found'), 404);
            }

            return $this->successResponse(new FaqCategoryResource($this->faqCategoryService->publicDetail($id, $tenantId)));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse([], __('faqs::app.faq-categories.not-found'), 404);
        } catch (\Exception $e) {
            Log::error('FaqCategory vendor show error: '.$e->getMessage());

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Faqs\App\Contracts\FaqServiceInterface;
use Modules\Faqs\App\resources\Vendor\Faq\FaqCollection;
use Modules\Faqs\App\resources\Vendor\Faq\FaqResource;

class FaqController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected FaqServiceInterface $faqService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:faqs.show'])->only(['index', 'show']);
    }

    /**
     * Lazily resolve the tenant_id from the middleware-merged request value.
     *
     * The shared ResolveVendorTenantMiddleware (from Modules/Vendor) reads
     * X-Tenant-ID, validates an approved tenant_vendors row, and merges
     * the resolved tenant_id into the request via $request->merge().
     * We read it here, never in the constructor — Laravel instantiates
     * controllers once for middleware gathering before the pipeline runs,
     * so a constructor-captured value would always be null. (See the
     * 030-vendor-audit post-merge review for the identical bug.)
     */
    protected function tenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $data = $this->faqService->getAll(
                [
                    'isActive' => 1,
                    'tenantId' => $tenantId,
                    'search' => $request->string('search')->trim()->limit(150, '')->toString(),
                    'faqCategoryId' => $request->integer('faqCategoryId') ?: null,
                ],
                with: ['translations', 'faqCategory.translations'],
                sortBy: 'sort_order',
                sortDirection: 'asc',
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new FaqCollection($data));
        } catch (\Exception $e) {
            Log::error('Faq vendor index error: '.$e->getMessage());

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $faq = $this->faqService->findOneById($id, with: ['translations', 'faqCategory.translations']);

            $tenantId = $this->tenantId();

            if ($tenantId === null || (int) $faq->tenant_id !== $tenantId) {
                return $this->errorResponse([], __('faqs::app.faqs.not-found'), 404);
            }

            return $this->successResponse(new FaqResource($faq));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse([], __('faqs::app.faqs.not-found'), 404);
        } catch (\Exception $e) {
            Log::error('Faq vendor show error: '.$e->getMessage());

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}

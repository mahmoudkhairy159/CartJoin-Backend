<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Faqs\App\Contracts\FaqServiceInterface;
use Modules\Faqs\App\resources\User\Faq\FaqCollection;
use Modules\Faqs\App\resources\User\Faq\FaqResource;

class FaqController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected FaqServiceInterface $faqService
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);
        // No auth middleware — storefront browsing is public (guests allowed),
        // matching the Storefront module's contract. The guard stays the
        // default driver so authenticated calls still resolve their tenant.
    }

    /**
     * Resolve the customer's tenant_id from the active guard.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->faqService->getAll(
                [
                    'isActive' => 1,
                    'tenantId' => $this->resolvedTenantId(),
                    'faqCategoryId' => $request->integer('category_id') ?: null,
                ],
                with: ['translations', 'faqCategory.translations'],
                sortBy: 'sort_order',
                sortDirection: 'asc',
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new FaqCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $faq = $this->faqService->findOneById($id, with: ['translations', 'faqCategory.translations']);

            if (! $faq->is_active || (int) $faq->tenant_id !== $this->resolvedTenantId()) {
                return $this->errorResponse([], __('faqs::app.faqs.not-found'), 404);
            }

            return $this->successResponse(new FaqResource($faq));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('faqs::app.faqs.not-found'), 404);
        }
    }
}

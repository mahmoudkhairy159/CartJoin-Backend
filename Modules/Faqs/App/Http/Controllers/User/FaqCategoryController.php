<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Faqs\App\Contracts\FaqCategoryServiceInterface;
use Modules\Faqs\App\resources\User\FaqCategory\FaqCategoryCollection;
use Modules\Faqs\App\resources\User\FaqCategory\FaqCategoryResource;

class FaqCategoryController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected FaqCategoryServiceInterface $faqCategoryService
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = Auth::guard($this->guard)->user()?->tenant_id;

        abort_if($tenantId === null, 401);

        return (int) $tenantId;
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->faqCategoryService->getAll(
                ['isActive' => 1, 'tenantId' => $this->resolvedTenantId()],
                with: ['translations'],
                sortBy: 'sort_order',
                sortDirection: 'asc',
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new FaqCategoryCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $category = $this->faqCategoryService->findOneById($id, with: ['translations']);

            if (! $category->is_active || (int) $category->tenant_id !== $this->resolvedTenantId()) {
                return $this->errorResponse([], __('faqs::app.faq-categories.not-found'), 404);
            }

            return $this->successResponse(new FaqCategoryResource($category));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('faqs::app.faq-categories.not-found'), 404);
        }
    }
}

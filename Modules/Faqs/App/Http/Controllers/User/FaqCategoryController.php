<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Faqs\App\Contracts\FaqCategoryServiceInterface;
use Modules\Faqs\App\Http\Requests\User\ListFaqCategoriesRequest;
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
        // No auth middleware — storefront browsing is public (guests allowed),
        // matching the Storefront module's contract. The guard stays the
        // default driver so authenticated calls still resolve their tenant.
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(ListFaqCategoriesRequest $request): JsonResponse
    {
        try {
            $data = $this->faqCategoryService->publicList(
                $this->resolvedTenantId(),
                (int) $request->validated('per_page', config('app.pagination.per_page')),
            );

            return $this->successResponse(new FaqCategoryCollection($data));
        } catch (TenantContextMissing $e) {
            throw $e;
        } catch (\Exception $e) {
            report($e);

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $category = $this->faqCategoryService->publicDetail($id, $this->resolvedTenantId());

            return $this->successResponse(new FaqCategoryResource($category));
        } catch (TenantContextMissing $e) {
            throw $e;
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('faqs::app.faq-categories.not-found'), 404);
        } catch (\Exception $e) {
            report($e);

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Review\App\Contracts\ReviewModerationServiceInterface;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Http\Requests\Admin\Review\PlatformReviewDecisionRequest;
use Modules\Review\App\Http\Resources\User\Review\ReviewCollection;
use Modules\Review\App\Http\Resources\User\Review\ReviewResource;

/**
 * Platform-admin surface: cross-tenant abuse-pattern oversight and a
 * platform-level takedown (hide). Deliberately read-mostly — moderation
 * decisions belong to the tenant; the platform steps in only to take
 * something down across the marketplace.
 */
class ReviewController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly ReviewServiceInterface $reviewService,
        protected readonly ReviewModerationServiceInterface $moderationService,
    ) {
        Auth::setDefaultDriver('admin-api');

        $this->middleware('auth:admin-api');
        $this->middleware('permission:reviews.show')->only(['index', 'show']);
        $this->middleware('permission:reviews.reject')->only(['destroy', 'restore']);
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->reviewService->listGlobal(
            $request->query(),
            (int) $request->get('per_page', 15),
        );

        return $this->successResponse(
            new ReviewCollection($paginator),
            __('review::app.reviews.list-retrieved'),
        );
    }

    public function show(int $review): JsonResponse
    {
        $found = $this->reviewService->findGlobal($review);

        if (! $found) {
            abort(404, __('review::app.errors.not-found'));
        }

        // `product`/`user` feed the resource's display-only product/user
        // names; product is translatable, so its translations load with it.
        return $this->successResponse(
            new ReviewResource($found->load(['images', 'responses', 'product.translations', 'user',
                'moderationHistory' => fn ($events) => $events->where('tenant_id', $found->tenant_id)->limit(50)])),
            __('review::app.reviews.retrieved'),
        );
    }

    /**
     * Platform-level takedown: hides the review from every storefront without
     * deleting the underlying data.
     */
    public function destroy(PlatformReviewDecisionRequest $request, int $review): JsonResponse
    {
        $found = $this->reviewService->findGlobal($review);

        if (! $found) {
            abort(404, __('review::app.errors.not-found'));
        }

        $hidden = $this->moderationService->hide($found, $request->validated('reason'),
            $request->integer('expected_revision'), Auth::guard('admin-api')->user());

        return $this->successResponse(
            new ReviewResource($hidden),
            __('review::app.reviews.taken-down'),
        );
    }

    public function restore(PlatformReviewDecisionRequest $request, int $review): JsonResponse
    {
        $found = $this->reviewService->findGlobal($review) ?? abort(404, __('review::app.errors.not-found'));
        $restored = $this->moderationService->restore($found, $request->validated('reason'),
            $request->integer('expected_revision'), Auth::guard('admin-api')->user());

        return $this->successResponse(new ReviewResource($restored), __('review::app.reviews.restored'));
    }
}

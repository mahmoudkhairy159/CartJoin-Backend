<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Services\Tenancy\StorefrontTenantResolver;
use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Contracts\ReviewReportServiceInterface;
use Modules\Review\App\Enums\ReviewReportReason;
use Modules\Review\App\Enums\ReviewVoteType;
use Modules\Review\App\Exceptions\ReviewValidationException;
use Modules\Review\App\Http\Requests\User\Review\ListPublicQuestionsRequest;
use Modules\Review\App\Http\Requests\User\Review\ListPublicReviewsRequest;
use Modules\Review\App\Http\Requests\User\Review\MyReviewPageRequest;
use Modules\Review\App\Http\Requests\User\Review\StoreQuestionRequest;
use Modules\Review\App\Http\Requests\User\Review\ReportReviewRequest;
use Modules\Review\App\Http\Requests\User\Review\StoreReviewRequest;
use Modules\Review\App\Http\Requests\User\Review\UpdateReviewRequest;
use Modules\Review\App\Http\Requests\User\Review\UploadReviewImageRequest;
use Modules\Review\App\Http\Requests\User\Review\VoteRequest;
use Modules\Review\App\Http\Resources\User\Review\ProductQuestionCollection;
use Modules\Review\App\Http\Resources\User\Review\PublicReviewCollection;
use Modules\Review\App\Http\Resources\User\Review\PublicReviewResource;
use Modules\Review\App\Http\Resources\User\Review\RatingSummaryResource;
use Modules\Review\App\Http\Resources\User\Review\ReviewCollection;
use Modules\Review\App\Http\Resources\User\Review\ReviewImageResource;
use Modules\Review\App\Http\Resources\User\Review\ReviewResource;

/**
 * The customer + public storefront surface. Public read endpoints
 * (approved reviews, summary, published questions) work without auth; every
 * write requires the `user-api` guard.
 *
 * The public review list, summary and questions require a storefront-visible product in
 * the resolved tenant.
 */
class ReviewController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly ReviewServiceInterface $reviewService,
        private readonly TenantContextInterface $tenantContext,
        private readonly StorefrontTenantResolver $storefrontTenant,
    ) {
        Auth::setDefaultDriver('user-api');

        // Resolve visibility before validating pagination, including for anonymous readers.
        $this->middleware(function (Request $request, Closure $next): JsonResponse {
            return $this->forStorefrontProduct(
                $request,
                (int) $request->route('product'),
                fn () => $next($request),
            );
        })->only('publicQuestions');
    }

    // ------------------------------------------------------------------
    // Public storefront reads use the current store and publication rules.
    // ------------------------------------------------------------------

    public function publicIndex(ListPublicReviewsRequest $request, int $product): JsonResponse
    {
        return $this->forStorefrontProduct($request, $product, function (int $tenantId) use ($request, $product): JsonResponse {
            $paginator = $this->reviewService->listApprovedForProduct(
                $tenantId,
                $product,
                $request->safe()->except(['page', 'per_page']),
                (int) ($request->validated('per_page') ?? 15),
            );

            return $this->successResponse(new PublicReviewCollection($paginator), __('review::app.reviews.list-retrieved'));
        });
    }

    public function summary(Request $request, int $product): JsonResponse
    {
        return $this->forStorefrontProduct($request, $product, function (int $tenantId) use ($product): JsonResponse {
            $summary = $this->reviewService->ratingSummary($tenantId, $product);

            return $this->successResponse(new RatingSummaryResource($summary), __('review::app.reviews.summary-retrieved'));
        });
    }

    private function forStorefrontProduct(Request $request, int $productId, Closure $action): JsonResponse
    {
        $withinTenant = function (int $tenantId) use ($productId, $action): JsonResponse {
            abort_unless($this->reviewService->storefrontProductExists($tenantId, $productId), 404, __('review::app.errors.not-found'));

            return $action($tenantId);
        };

        if (($tenantId = $this->tenantContext->id()) !== null) {
            return $withinTenant($tenantId);
        }

        $tenant = $this->storefrontTenant->resolveTenant($request);

        return $this->tenantContext->run($tenant, Surface::STOREFRONT_PUBLIC, Origin::STOREFRONT_ADDRESS,
            fn (): JsonResponse => $withinTenant((int) $tenant->getKey()));
    }

    public function publicQuestions(ListPublicQuestionsRequest $request, int $product): JsonResponse
    {
        $paginator = $this->reviewService->listPublishedQuestionsForProduct(
            $this->tenantContext->id() ?? abort(404),
            $product,
            (int) $request->validated('per_page', 15),
        );

        return $this->successResponse(
            new ProductQuestionCollection($paginator),
            __('review::app.questions.list-retrieved'),
        );
    }

    // ------------------------------------------------------------------
    // Authenticated customer writes
    // ------------------------------------------------------------------

    public function store(StoreReviewRequest $request, Product $product): JsonResponse
    {
        try {
            $review = $this->reviewService->submit(
                array_merge($request->validated(), ['product_id' => $product->id]),
                Auth::guard('user-api')->user(),
                (int) $product->tenant_id,
            );
        } catch (ReviewValidationException $e) {
            return $e->render();
        }

        return $this->successResponse(
            new ReviewResource($review),
            __('review::app.reviews.submitted'),
            201,
        );
    }

    public function update(UpdateReviewRequest $request, Product $product, int $review): JsonResponse
    {
        $found = $this->findOwnOr404($product, $review);

        $updated = $this->reviewService->update($found, $request->validated(), Auth::guard('user-api')->user());

        return $this->successResponse(
            new ReviewResource($updated),
            __('review::app.reviews.updated'),
        );
    }

    public function destroy(Product $product, int $review): JsonResponse
    {
        $found = $this->findOwnOr404($product, $review);

        $this->reviewService->delete($found, Auth::guard('user-api')->user());

        return $this->messageResponse(
            __('review::app.reviews.deleted'),
        );
    }

    public function vote(VoteRequest $request, Product $product, int $review): JsonResponse
    {
        return $this->forStorefrontProduct($request, (int) $product->id, function (int $tenantId) use ($product, $review, $request): JsonResponse {
            $found = $this->reviewService->findApproved($tenantId, (int) $product->id, $review) ?? abort(404);
            $vote = ReviewVoteType::from(ReviewVoteType::toArray()[strtoupper((string) $request->validated('vote'))]);
            $updated = $this->reviewService->vote($found, Auth::guard('user-api')->user(), $vote);

            return $this->successResponse(new PublicReviewResource($updated), __('review::app.reviews.voted'));
        });
    }

    public function mine(MyReviewPageRequest $request): JsonResponse
    {
        $tenantId = $this->tenantContext->id() ?? abort(404);
        $result = $this->reviewService->listForUser((int) Auth::guard('user-api')->id(), $tenantId, perPage: (int) $request->validated('per_page', 15));

        return $this->successResponse(new ReviewCollection($result));
    }

    public function report(ReportReviewRequest $request, int $product, int $review, ReviewReportServiceInterface $reports): JsonResponse
    {
        return $this->forStorefrontProduct($request, $product, function (int $tenantId) use ($product, $review, $request, $reports): JsonResponse {
            $found = $this->reviewService->findApproved($tenantId, $product, $review) ?? abort(404);
            $reports->report($found, (int) Auth::guard('user-api')->id(), ReviewReportReason::from($request->integer('reason')));

            return $this->successResponse([]);
        });
    }

    public function eligibleItems(MyReviewPageRequest $request): JsonResponse
    {
        $tenantId = $this->tenantContext->id() ?? abort(404);
        $result = $this->reviewService->eligibleItems((int) Auth::guard('user-api')->id(), $tenantId, (int) $request->validated('per_page', 15));

        return $this->successResponse($result);
    }

    public function uploadImage(UploadReviewImageRequest $request, Product $product, int $review): JsonResponse
    {
        $found = $this->findOwnOr404($product, $review);

        try {
            $image = $this->reviewService->uploadImage($found, $request->file('image'), Auth::guard('user-api')->user());
        } catch (ReviewValidationException $e) {
            return $e->render();
        }

        return $this->successResponse(
            new ReviewImageResource($image),
            __('review::app.reviews.image-uploaded'),
            201,
        );
    }

    public function removeImage(Product $product, int $review, int $image): JsonResponse
    {
        $this->reviewService->removeImage($this->findOwnOr404($product, $review), $image, Auth::guard('user-api')->user());

        return $this->successResponse([]);
    }

    public function askQuestion(StoreQuestionRequest $request, Product $product): JsonResponse
    {
        $question = $this->reviewService->askQuestion(
            array_merge($request->validated(), ['product_id' => $product->id]),
            Auth::guard('user-api')->user(),
            (int) $product->tenant_id,
        );

        return $this->successResponse(
            ['id' => $question->id],
            __('review::app.questions.asked'),
            201,
        );
    }

    protected function findOwnOr404(Product $product, int $reviewId)
    {
        $tenantId = $this->tenantContext->id() ?? (int) $this->storefrontTenant->resolveTenant(request())->getKey();
        abort_unless((int) $product->tenant_id === $tenantId, 404, __('review::app.errors.not-found'));
        $found = $this->reviewService->findForUser(
            (int) Auth::guard('user-api')->id(),
            $tenantId,
            $reviewId,
        );

        if (! $found || (int) $found->product_id !== (int) $product->id) {
            abort(404, __('review::app.errors.not-found'));
        }

        return $found;
    }
}

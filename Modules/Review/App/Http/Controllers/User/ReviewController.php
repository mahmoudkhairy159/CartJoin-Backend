<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Controllers\User;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Enums\ReviewVoteType;
use Modules\Review\App\Exceptions\ReviewValidationException;
use Modules\Review\App\Http\Requests\User\Review\StoreQuestionRequest;
use Modules\Review\App\Http\Requests\User\Review\StoreReviewRequest;
use Modules\Review\App\Http\Requests\User\Review\UpdateReviewRequest;
use Modules\Review\App\Http\Requests\User\Review\VoteRequest;
use Modules\Review\App\Http\Resources\User\Review\ProductQuestionCollection;
use Modules\Review\App\Http\Resources\User\Review\RatingSummaryResource;
use Modules\Review\App\Http\Resources\User\Review\ReviewCollection;
use Modules\Review\App\Http\Resources\User\Review\ReviewResource;

/**
 * The customer + public storefront surface. Public read endpoints
 * (approved reviews, summary, published questions) work without auth; every
 * write requires the `user-api` guard.
 *
 * Tenant identity for the public surface is resolved from the product's own
 * tenant via the `{product}` route binding (the product is looked up first,
 * then its tenant scopes the reviews). The customer's own reviews resolve
 * tenant from the resolved context / product.
 */
class ReviewController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly ReviewServiceInterface $reviewService,
    ) {
        Auth::setDefaultDriver('user-api');
    }

    // ------------------------------------------------------------------
    // Public storefront reads (no auth) — resolved via product binding
    // ------------------------------------------------------------------

    /**
     * Approved reviews for a product (public).
     *
     * The product slug/ID is resolved by route-model-binding; the tenant is
     * the product's own tenant.
     */
    public function publicIndex(Request $request, Product $product): JsonResponse
    {
        $tenantId = (int) $product->tenant_id;

        $paginator = $this->reviewService->listApprovedForProduct(
            $tenantId,
            (int) $product->id,
            $request->query(),
            (int) $request->get('per_page', 15),
        );

        return $this->successResponse(
            new ReviewCollection($paginator),
            __('review::app.reviews.list-retrieved'),
        );
    }

    public function summary(Request $request, Product $product): JsonResponse
    {
        $summary = $this->reviewService->ratingSummary((int) $product->tenant_id, (int) $product->id);

        return $this->successResponse(
            new RatingSummaryResource($summary),
            __('review::app.reviews.summary-retrieved'),
        );
    }

    public function publicQuestions(Request $request, Product $product): JsonResponse
    {
        $paginator = $this->reviewService->listPublishedQuestionsForProduct(
            (int) $product->tenant_id,
            (int) $product->id,
            (int) $request->get('per_page', 15),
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

        $updated = $this->reviewService->update($found, $request->validated());

        return $this->successResponse(
            new ReviewResource($updated),
            __('review::app.reviews.updated'),
        );
    }

    public function destroy(Product $product, int $review): JsonResponse
    {
        $found = $this->findOwnOr404($product, $review);

        $this->reviewService->delete($found);

        return $this->messageResponse(
            __('review::app.reviews.deleted'),
        );
    }

    public function vote(VoteRequest $request, Product $product, int $review): JsonResponse
    {
        $found = $this->findOwnOr404($product, $review);

        // The API exposes the vote by lowercase name (helpful|not_helpful);
        // resolve to the int-backed enum via the uppercase case name.
        $vote = ReviewVoteType::from(ReviewVoteType::toArray()[strtoupper((string) $request->validated('vote'))]);

        $updated = $this->reviewService->vote(
            $found,
            Auth::guard('user-api')->user(),
            $vote,
        );

        return $this->successResponse(
            new ReviewResource($updated),
            __('review::app.reviews.voted'),
        );
    }

    public function uploadImage(Request $request, Product $product, int $review): JsonResponse
    {
        $found = $this->findOwnOr404($product, $review);

        $request->validate(['image' => ['required', 'image', 'max:5120']]);

        try {
            $image = $this->reviewService->uploadImage($found, $request->file('image'));
        } catch (ReviewValidationException $e) {
            return $e->render();
        }

        return $this->successResponse(
            ['id' => $image->id, 'path' => $image->path, 'url' => $image->url],
            __('review::app.reviews.image-uploaded'),
            201,
        );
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
        $found = $this->reviewService->findForUser(
            (int) Auth::guard('user-api')->id(),
            (int) $product->tenant_id,
            $reviewId,
        );

        if (! $found) {
            abort(404, __('review::app.errors.not-found'));
        }

        return $found;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Http\Requests\Vendor\Review\VendorAnswerQuestionRequest;
use Modules\Review\App\Http\Resources\Vendor\Review\ProductQuestionCollection;
use Modules\Review\App\Http\Resources\Vendor\Review\ProductQuestionResource;

/**
 * Vendor-scoped Q&A: a vendor may read and answer questions on their own
 * products within the active workspace. Wrong-vendor access returns 404,
 * never 403.
 */
class ProductAnswerController
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly ReviewServiceInterface $reviewService,
    ) {}

    /**
     * Questions that touch this vendor's products, within the active workspace.
     */
    public function index(Request $request): JsonResponse
    {
        $paginator = $this->reviewService->listQuestionsForVendor(
            $this->resolveVendorId(),
            $this->resolveTenantId($request),
            $request->query(),
            (int) $request->get('per_page', 15),
        );

        return $this->successResponse(
            new ProductQuestionCollection($paginator),
            __('review::app.questions.list-retrieved'),
        );
    }

    public function show(Request $request, int $question): JsonResponse
    {
        $found = $this->findOwnOr404($request, $question);

        return $this->successResponse(
            // loadMissing: findQuestionForVendor() already eager-loads
            // `answers` (and `product`) for the has_answer flag.
            new ProductQuestionResource($found->loadMissing('answers')),
            __('review::app.questions.retrieved'),
        );
    }

    public function answer(VendorAnswerQuestionRequest $request, int $question): JsonResponse
    {
        $vendorId = $this->resolveVendorId();
        $tenantId = $this->resolveTenantId($request);

        // Resolve the question through the vendor-scoped read so a question on
        // another vendor's product surfaces as 404 before the write attempt.
        $found = $this->reviewService->findQuestionForVendor($vendorId, $tenantId, $question);

        if (! $found) {
            abort(404, __('review::app.errors.not-found'));
        }

        $answer = $this->reviewService->answerQuestion(
            $found,
            (string) $request->input('answer'),
            $request->user('vendor-api'),
            $vendorId,
            $tenantId,
        );

        return $this->successResponse(
            ['id' => $answer->id],
            __('review::app.questions.answered'),
            201,
        );
    }

    protected function findOwnOr404(Request $request, int $questionId)
    {
        $found = $this->reviewService->findQuestionForVendor(
            $this->resolveVendorId(),
            $this->resolveTenantId($request),
            $questionId,
        );

        if (! $found) {
            abort(404, __('review::app.errors.not-found'));
        }

        return $found;
    }

    protected function resolveVendorId(): int
    {
        return (int) auth('vendor-api')->user()?->vendor_id;
    }

    protected function resolveTenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Http\Requests\Vendor\Review\VendorAnswerQuestionRequest;
use Modules\Review\App\Repositories\ProductQuestionRepository;

/**
 * Vendor-scoped Q&A: a vendor may answer questions on their own products
 * within the active workspace. Wrong-vendor access returns 404, never 403.
 */
class ProductAnswerController
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly ReviewServiceInterface $reviewService,
    ) {}

    public function answer(VendorAnswerQuestionRequest $request, int $question): JsonResponse
    {
        $vendorId = $this->resolveVendorId();
        $tenantId = $this->resolveTenantId($request);

        // Resolve the question through the vendor-scoped read so a question on
        // another vendor's product surfaces as 404 before the write attempt.
        $questionRepository = app(ProductQuestionRepository::class);
        $found = $questionRepository->findForVendor($vendorId, $tenantId, $question);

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

    protected function resolveVendorId(): int
    {
        return (int) auth('vendor-api')->user()?->vendor_id;
    }

    protected function resolveTenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Review\App\Contracts\ReviewModerationServiceInterface;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Http\Requests\Tenant\Review\ListTenantQuestionsRequest;
use Modules\Review\App\Http\Requests\Tenant\Review\ListTenantReviewsRequest;
use Modules\Review\App\Http\Requests\Tenant\Review\AnswerQuestionRequest;
use Modules\Review\App\Http\Requests\Tenant\Review\ApproveReviewRequest;
use Modules\Review\App\Http\Requests\Tenant\Review\RejectReviewRequest;
use Modules\Review\App\Http\Requests\Tenant\Review\RespondRequest;
use Modules\Review\App\Http\Requests\Tenant\Review\UpdateReviewSettingsRequest;
use Modules\Review\App\Http\Resources\Tenant\Review\ProductQuestionCollection;
use Modules\Review\App\Http\Resources\Tenant\Review\ProductQuestionResource;
use Modules\Review\App\Http\Resources\User\Review\ReviewCollection;
use Modules\Review\App\Http\Resources\User\Review\ReviewResource;

/**
 * The tenant admin moderation surface — the only authority that moves a
 * review's status after submission. Also owns the per-tenant
 * `review_auto_approve` setting and the Q&A moderation (publish/hide/answer).
 */
class ReviewController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly ReviewServiceInterface $reviewService,
        protected readonly ReviewModerationServiceInterface $moderationService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:reviews.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:reviews.approve')->only(['approve']);
        $this->middleware('tenantPermission:reviews.reject')->only(['reject']);
        $this->middleware('tenantPermission:reviews.respond')->only(['respond']);
        $this->middleware('tenantPermission:review_settings.manage')->only(['settings', 'updateSettings']);
        $this->middleware('tenantPermission:reviews.show')->only(['questionsIndex', 'showQuestion']);
        $this->middleware('tenantPermission:reviews.approve')->only(['publishQuestion']);
        $this->middleware('tenantPermission:reviews.respond')->only(['answerQuestion']);
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(ListTenantReviewsRequest $request): JsonResponse
    {
        $paginator = $this->reviewService->listForTenant(
            $this->resolvedTenantId(),
            $request->safe()->except(['page', 'per_page']),
            (int) ($request->validated('per_page') ?? 15),
        );

        return $this->successResponse(
            new ReviewCollection($paginator),
            __('review::app.reviews.list-retrieved'),
        );
    }

    public function show(int $review): JsonResponse
    {
        $found = $this->reviewService->findTenantDetail($this->resolvedTenantId(), $review)
            ?? abort(404, __('review::app.errors.not-found'));

        return $this->successResponse(
            new ReviewResource($found),
            __('review::app.reviews.retrieved'),
        );
    }

    public function approve(ApproveReviewRequest $request, int $review): JsonResponse
    {
        $found = $this->findOr404($review);

        $approved = $this->moderationService->approve($found, $request->integer('expected_revision'),
            Auth::guard('tenant-api')->user(), $request->validated('reason'));

        return $this->successResponse(
            new ReviewResource($this->reviewService->tenantReviewDecision($this->resolvedTenantId(), $approved)),
            __('review::app.reviews.approved'),
        );
    }

    public function reject(RejectReviewRequest $request, int $review): JsonResponse
    {
        $found = $this->findOr404($review);

        $rejected = $this->moderationService->reject($found, $request->validated('reason'),
            $request->integer('expected_revision'), Auth::guard('tenant-api')->user());

        return $this->successResponse(
            new ReviewResource($this->reviewService->tenantReviewDecision($this->resolvedTenantId(), $rejected)),
            __('review::app.reviews.rejected'),
        );
    }

    public function respond(RespondRequest $request, int $review): JsonResponse
    {
        $found = $this->findOr404($review);

        $response = $this->reviewService->respond(
            $found,
            (string) $request->input('body'),
            Auth::guard('tenant-api')->user(),
            // No vendor scope on the tenant surface — the tenant admin replies
            // as the store. $asStore = true skips the vendor-ownership check;
            // the tenant-scoped read above already gated this to the tenant.
            0,
            $this->resolvedTenantId(),
            true,
        );

        return $this->successResponse(
            ['id' => $response->id],
            __('review::app.reviews.responded'),
            201,
        );
    }

    public function settings(): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();

        return $this->successResponse(
            [
                'review_auto_approve' => $this->moderationService->autoApprove($tenantId),
                'review_inbox_invitations' => $this->moderationService->inboxInvitationsEnabled($tenantId),
            ],
            __('review::app.reviews.settings-retrieved'),
        );
    }

    public function updateSettings(UpdateReviewSettingsRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->moderationService->updateSettings(
            $this->resolvedTenantId(),
            (bool) $data['review_auto_approve'],
            isset($data['review_inbox_invitations']) ? (bool) $data['review_inbox_invitations'] : null,
            $request->user('tenant-api'),
        );

        return $this->settings();
    }

    // ------------------------------------------------------------------
    // Q&A moderation
    // ------------------------------------------------------------------

    public function questionsIndex(ListTenantQuestionsRequest $request): JsonResponse
    {
        $paginator = $this->reviewService->listQuestionsForTenant(
            $this->resolvedTenantId(),
            $request->safe()->except(['page', 'per_page']),
            (int) ($request->validated('per_page') ?? 15),
        );

        return $this->successResponse(
            new ProductQuestionCollection($paginator),
            __('review::app.questions.list-retrieved'),
        );
    }

    public function showQuestion(int $question): JsonResponse
    {
        $found = $this->reviewService->findTenantQuestionDetail($this->resolvedTenantId(), $question)
            ?? abort(404, __('review::app.errors.not-found'));

        return $this->successResponse(
            new ProductQuestionResource($found),
            __('review::app.questions.retrieved'),
        );
    }

    public function publishQuestion(int $question): JsonResponse
    {
        $found = $this->findQuestionOr404($question);

        $published = $this->moderationService->publishQuestion($found);

        return $this->successResponse(
            new ProductQuestionResource($this->reviewService->tenantQuestionDecision($this->resolvedTenantId(), $published)),
            __('review::app.questions.published'),
        );
    }

    public function answerQuestion(AnswerQuestionRequest $request, int $question): JsonResponse
    {
        $found = $this->findQuestionOr404($question);

        $answer = $this->reviewService->answerQuestion(
            $found,
            (string) $request->input('answer'),
            Auth::guard('tenant-api')->user(),
            tenantId: $this->resolvedTenantId(),
        );

        return $this->successResponse(
            ['id' => $answer->id],
            __('review::app.questions.answered'),
            201,
        );
    }

    protected function findOr404(int $reviewId)
    {
        $found = $this->reviewService->findForTenant($this->resolvedTenantId(), $reviewId);

        if (! $found) {
            abort(404, __('review::app.errors.not-found'));
        }

        return $found;
    }

    protected function findQuestionOr404(int $questionId)
    {
        $found = $this->reviewService->findQuestionForTenant($this->resolvedTenantId(), $questionId);

        if (! $found) {
            abort(404, __('review::app.errors.not-found'));
        }

        return $found;
    }
}

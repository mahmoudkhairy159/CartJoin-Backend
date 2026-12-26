<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Review\App\Contracts\ReviewModerationServiceInterface;
use Modules\Review\App\Contracts\ReviewReminderOperationsInterface;
use Modules\Review\App\Http\Requests\Tenant\Reminder\RetryReviewReminderRequest;
use Modules\Review\App\Http\Requests\Tenant\Reminder\ReviewReminderPageRequest;
use Modules\Review\App\Http\Resources\Tenant\Reminder\ReviewReminderResource;
use Modules\Review\App\Support\ReviewReminderMode;

final class ReviewReminderController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly ReviewReminderOperationsInterface $operations,
        private readonly TenantContextInterface $context,
        private readonly ReviewModerationServiceInterface $settings,
    ) {}

    public function index(ReviewReminderPageRequest $request): JsonResponse
    {
        $tenantId = $this->context->id() ?? abort(404);
        $rows = $this->operations->listing($tenantId, (int) $request->validated('per_page', 20));
        $mode = ReviewReminderMode::active();
        $enabled = $mode === ReviewReminderMode::TEST
            || ($mode === ReviewReminderMode::INBOX && $this->settings->inboxInvitationsEnabled($tenantId));

        return $this->successResponse(['items' => ReviewReminderResource::collection($rows)->resolve(), 'current_page' => $rows->currentPage(),
            'last_page' => $rows->lastPage(), 'total' => $rows->total(), 'enabled' => $enabled,
            'test_adapter_only' => $mode !== ReviewReminderMode::INBOX]);
    }

    public function show(ReviewReminderPageRequest $request, int $reminder): JsonResponse
    {
        return $this->successResponse($this->operations->detail(
            $this->context->id() ?? abort(404), $reminder, (int) $request->validated('per_page', 20),
        ));
    }

    public function retry(RetryReviewReminderRequest $request, int $reminder): JsonResponse
    {
        $this->operations->retry((int) $this->context->id(), $reminder, (int) auth('tenant-api')->id(), trim($request->validated('reason')));

        return $this->successResponse(['queued_for_recheck' => true]);
    }
}

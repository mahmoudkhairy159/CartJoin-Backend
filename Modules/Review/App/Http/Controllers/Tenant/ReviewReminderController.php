<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Review\App\Contracts\ReviewReminderOperationsInterface;
use Modules\Review\App\Http\Requests\Tenant\Reminder\RetryReviewReminderRequest;
use Modules\Review\App\Http\Resources\Tenant\Reminder\ReviewReminderResource;

final class ReviewReminderController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly ReviewReminderOperationsInterface $operations, private readonly TenantContextInterface $context) {}

    public function index(Request $request): JsonResponse
    {
        $rows = $this->operations->listing((int) $this->context->id(), (int) $request->input('per_page', 20));

        return $this->successResponse(['items' => ReviewReminderResource::collection($rows)->resolve(), 'current_page' => $rows->currentPage(),
            'last_page' => $rows->lastPage(), 'total' => $rows->total(), 'enabled' => config('review.reminders_enabled', false) && app()->environment(['local', 'testing']), 'test_adapter_only' => true]);
    }

    public function show(Request $request, int $reminder): JsonResponse
    {
        return $this->successResponse($this->operations->detail((int) $this->context->id(), $reminder, (int) $request->input('per_page', 20)));
    }

    public function retry(RetryReviewReminderRequest $request, int $reminder): JsonResponse
    {
        $this->operations->retry((int) $this->context->id(), $reminder, (int) auth('tenant-api')->id(), trim($request->validated('reason')));

        return $this->successResponse(['queued_for_recheck' => true]);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Review\App\Contracts\ReviewReportServiceInterface;
use Modules\Review\App\Http\Requests\Tenant\Review\ListReviewReportsRequest;
use Modules\Review\App\Http\Resources\Tenant\Review\ReviewReportResource;

final class ReviewReportController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly TenantContextInterface $tenant,
        private readonly ReviewReportServiceInterface $reports,
    ) {}

    public function index(ListReviewReportsRequest $request): JsonResponse
    {
        $reviewId = $request->validated('review_id');
        $page = $this->reports->open($this->tenant->id() ?? abort(404), $reviewId === null ? null : (int) $reviewId);

        return $this->successResponse($page->through(fn ($report) => new ReviewReportResource($report)));
    }

    public function resolve(Request $request, int $report): JsonResponse
    {
        $this->reports->resolve($this->tenant->id() ?? abort(404), $report, $request->user('tenant-api'));

        return $this->successResponse([]);
    }
}

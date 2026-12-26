<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Reports\App\Contracts\BranchOperationsInterface;
use Modules\Reports\App\Http\Requests\Tenant\BranchOperationsRequest;

final readonly class BranchOperationsController
{
    use ApiResponseTrait;

    public function __invoke(BranchOperationsRequest $request, TenantContextInterface $context, BranchOperationsInterface $report): JsonResponse
    {
        return $this->successResponse($report->summarize(
            (int) $context->id(),
            $request->branchId(),
            $request->integer('per_page', 15),
        ));
    }
}

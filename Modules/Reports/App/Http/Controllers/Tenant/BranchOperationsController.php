<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reports\App\Contracts\BranchOperationsInterface;

final readonly class BranchOperationsController
{
    use ApiResponseTrait;

    public function __invoke(Request $request, TenantContextInterface $context, BranchOperationsInterface $report): JsonResponse
    {
        $input = $request->validate(['branch_id' => ['sometimes', 'integer', 'min:1'], 'tenant_id' => ['prohibited']]);

        return $this->successResponse($report->summarize((int) $context->id(), isset($input['branch_id']) ? (int) $input['branch_id'] : null,
            $request->integer('per_page', 15)));
    }
}

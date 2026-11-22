<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;
use Modules\Tenant\App\Http\Requests\Tenant\TenantBranch\UpdateBranchStaffAccessRequest;

final readonly class BranchStaffAccessController
{
    use ApiResponseTrait;

    public function __construct(private TenantContextInterface $context, private BranchStaffAccessInterface $access) {}

    public function show(Request $request, int $staffId): JsonResponse
    {
        return $this->successResponse($this->access->access((int) $this->context->id(), $staffId, $request->user('tenant-api')));
    }

    public function update(UpdateBranchStaffAccessRequest $request, int $staffId): JsonResponse
    {
        return $this->successResponse($this->access->replace((int) $this->context->id(), $staffId, $request->boolean('restricted'),
            $request->validated('branch_ids'), $request->user('tenant-api')));
    }
}

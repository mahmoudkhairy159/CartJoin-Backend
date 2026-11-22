<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Modules\Subscription\App\Exceptions\SubscriptionRuleViolation;
use Modules\Tenant\App\Exceptions\BranchLifecycleConflict;
use Modules\Tenant\App\Http\Requests\TenantBranchLifecycleRequest;

trait HandlesTenantBranchLifecycle
{
    abstract protected function lifecycleTenantId(): ?int;

    public function removalPreview(int $id): JsonResponse
    {
        try {
            return $this->successResponse($this->branchService->removalPreview($id, $this->lifecycleTenantId()));
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        }
    }

    public function transition(TenantBranchLifecycleRequest $request, int $id): JsonResponse
    {
        try {
            $branch = $this->branchService->transition($id, $this->lifecycleTenantId(), $request->validated(), $request->user($this->guard));
            $resource = $this->resourceClass();

            return $this->successResponse(new $resource($branch));
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        } catch (BranchLifecycleConflict $exception) {
            return $this->errorResponse($exception->blockers, $exception->getMessage(), 409);
        } catch (SubscriptionRuleViolation $exception) {
            return $this->errorResponse($exception->errors(), $exception->getMessage(), 422);
        }
    }
}

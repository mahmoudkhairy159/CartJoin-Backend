<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Settings\App\Http\Requests\Tenant\FeaturePolicy\ListFeaturePolicySubjectsRequest;
use Modules\Settings\App\Http\Requests\Tenant\FeaturePolicy\UpdateFeaturePolicyRequest;
use Modules\Settings\App\Http\Requests\Tenant\FeaturePolicy\UpdateFeaturePolicySubjectRequest;

final class FeaturePolicyController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly FeaturePolicyServiceInterface $policies,
        private readonly TenantContextInterface $tenancy,
    ) {}

    public function index(): JsonResponse
    {
        return $this->forCurrentTenant(fn (int $tenantId) => $this->policies->listPolicies($tenantId));
    }

    public function update(UpdateFeaturePolicyRequest $request, string $feature): JsonResponse
    {
        return $this->forCurrentTenant(fn (int $tenantId) => $this->policies->updateDefault(
            $tenantId,
            $feature,
            $request->boolean('master_enabled'),
            $request->boolean('default_enabled'),
        ));
    }

    public function subjects(ListFeaturePolicySubjectsRequest $request, string $feature): JsonResponse
    {
        return $this->forCurrentTenant(fn (int $tenantId) => $this->policies->listSubjects(
            $tenantId,
            $feature,
            trim((string) $request->validated('search')),
        ));
    }

    public function updateSubject(UpdateFeaturePolicySubjectRequest $request, string $feature, int $subject): JsonResponse
    {
        return $this->forCurrentTenant(fn (int $tenantId) => $this->policies->updateSubject(
            $tenantId,
            $feature,
            $subject,
            $request->boolean('enabled'),
        ));
    }

    public function resetSubject(string $feature, int $subject): JsonResponse
    {
        return $this->forCurrentTenant(fn (int $tenantId) => $this->policies->updateSubject($tenantId, $feature, $subject, null));
    }

    private function forCurrentTenant(callable $action): JsonResponse
    {
        $tenantId = $this->tenancy->id();

        try {
            if ($tenantId === null) {
                throw new ModelNotFoundException;
            }

            $response = $this->successResponse($action($tenantId));
        } catch (ModelNotFoundException) {
            $response = $this->errorResponse([], __('basemodule::app.not-found'), 404);
        } catch (ValidationException $exception) {
            $response = $this->errorResponse($exception->errors(), __('basemodule::app.validation-error-message'), 422);
        }

        return $response->header('Cache-Control', 'private, no-store');
    }
}

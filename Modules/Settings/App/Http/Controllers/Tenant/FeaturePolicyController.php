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
use Modules\Settings\App\Contracts\SettingRevisionReadInterface;
use Modules\Settings\App\Http\Requests\Tenant\FeaturePolicy\ListFeaturePolicySubjectsRequest;
use Modules\Settings\App\Http\Requests\Tenant\FeaturePolicy\UpdateFeaturePolicyRequest;
use Modules\Settings\App\Http\Requests\Tenant\FeaturePolicy\UpdateFeaturePolicySubjectRequest;
use Modules\Settings\App\Services\FeaturePolicyService;
use Modules\Settings\App\Services\SettingRevisions;

final class FeaturePolicyController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly FeaturePolicyServiceInterface $policies,
        private readonly TenantContextInterface $tenancy,
        private readonly SettingRevisionReadInterface $revisions,
    ) {}

    public function index(): JsonResponse
    {
        return $this->read(fn (int $tenantId) => $this->policies->listPolicies($tenantId));
    }

    public function update(UpdateFeaturePolicyRequest $request, string $feature): JsonResponse
    {
        return $this->write(fn (int $tenantId) => $this->policies->updateDefault(
            $tenantId,
            $feature,
            $request->boolean('master_enabled'),
            $request->boolean('default_enabled'),
            (int) SettingRevisions::expected($request, required: true),
            $request->validated('reason'),
        ));
    }

    public function subjects(ListFeaturePolicySubjectsRequest $request, string $feature): JsonResponse
    {
        return $this->read(fn (int $tenantId) => $this->policies->listSubjects(
            $tenantId,
            $feature,
            trim((string) $request->validated('search')),
        ));
    }

    public function updateSubject(UpdateFeaturePolicySubjectRequest $request, string $feature, int $subject): JsonResponse
    {
        return $this->write(fn (int $tenantId) => $this->policies->updateSubject(
            $tenantId,
            $feature,
            $subject,
            $request->isMethod('DELETE') ? null : $request->boolean('enabled'),
            (int) SettingRevisions::expected($request, required: true),
            $request->validated('reason'),
        ));
    }

    public function history(): JsonResponse
    {
        return $this->read(fn (int $tenantId) => array_map(
            static fn (array $entry): array => array_replace($entry, ['restorable' => false]),
            $this->revisions->history(FeaturePolicyService::REVISION_GROUP, $tenantId),
        ));
    }

    private function read(callable $action): JsonResponse
    {
        return $this->forCurrentTenant(fn (int $tenantId) => $this->revisions->read(
            FeaturePolicyService::REVISION_GROUP,
            $tenantId,
            fn () => $this->successResponse($action($tenantId)),
        ));
    }

    private function write(callable $action): JsonResponse
    {
        return $this->forCurrentTenant(function (int $tenantId) use ($action): JsonResponse {
            $result = $action($tenantId);

            return $this->successResponse($result['data'])->header(SettingRevisions::HEADER, (string) $result['revision']);
        });
    }

    private function forCurrentTenant(callable $action): JsonResponse
    {
        $tenantId = $this->tenancy->id();

        try {
            if ($tenantId === null) {
                throw new ModelNotFoundException;
            }

            $response = $action($tenantId);
        } catch (ModelNotFoundException) {
            $response = $this->errorResponse([], __('basemodule::app.not-found'), 404);
        } catch (ValidationException $exception) {
            $response = $this->errorResponse($exception->errors(), __('basemodule::app.validation-error-message'), 422);
        }

        return $response->header('Cache-Control', 'private, no-store');
    }
}

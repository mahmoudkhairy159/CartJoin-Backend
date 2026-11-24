<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Admin\App\Models\Admin;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\Settings\App\Contracts\FeatureReleaseWorkflowInterface;
use Modules\Settings\App\Contracts\SettingRevisionReadInterface;
use Modules\Settings\App\Http\Requests\Admin\Settings\FeatureReleaseRequest;
use Modules\Settings\App\Services\FeatureReleaseService;
use Modules\Settings\App\Services\SettingRevisions;
use Modules\Settings\App\Support\ReleaseGateRegistry;

final class FeatureReleaseController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly FeatureReleaseServiceInterface $releases,
        private readonly FeatureReleaseWorkflowInterface $workflow,
        private readonly SettingRevisionReadInterface $revisions,
    ) {
        $this->middleware('auth:admin-api');
        $this->middleware(function (Request $request, Closure $next): mixed {
            $action = $request->route('action');
            $permission = match (true) {
                $request->routeIs('admin-api.feature-releases.index', 'admin-api.feature-releases.show',
                    'admin-api.feature-releases.preview', 'admin-api.feature-releases.history',
                    'admin-api.feature-releases.history.preview') => 'show',
                $request->routeIs('admin-api.feature-releases.emergency-disable') => 'emergency',
                in_array($action, ['approve', 'complete'], true) => 'approve',
                default => 'manage',
            };
            $operator = $this->operator($permission, allowApprover: $action === 'rollback');
            if ($request->routeIs('admin-api.feature-releases.preview')) {
                abort_unless($operator->hasPermission('tenants.show'), 403);
            }

            return $next($request);
        });
    }

    public function index(): JsonResponse
    {
        return $this->successResponse(array_map($this->releases->detail(...), ReleaseGateRegistry::keys()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(string $key): JsonResponse
    {
        $this->assertKey($key);

        return $this->policyResponse($key);
    }

    public function preview(FeatureReleaseRequest $request, string $key): JsonResponse
    {
        $this->assertKey($key);
        $values = $request->validated();

        return $this->validatePolicy(fn () => $this->read($key, fn () => $this->successResponse(
            $this->releases->preview((int) $values['tenant_id'], $values['candidate'] ?? null, $key),
        )));
    }

    public function update(FeatureReleaseRequest $request, string $key): JsonResponse
    {
        $operator = $this->operator('manage');
        $this->assertKey($key);
        $values = $request->validated();

        return $this->validatePolicy(function () use ($request, $key, $values, $operator): JsonResponse {
            $pending = $this->workflow->save($key, $values, $values['reason'], $this->expected($request), (int) $operator->getKey());

            return $this->policyResponse($key, $pending ? 202 : 200);
        });
    }

    public function history(string $key): JsonResponse
    {
        $this->assertKey($key);

        return $this->read($key, fn () => $this->successResponse($this->releases->history($key)));
    }

    public function rollbackPreview(string $key, int $entry): JsonResponse
    {
        $this->assertKey($key);

        return $this->read($key, fn () => $this->successResponse($this->releases->rollbackPreview($key, $entry)));
    }

    public function restore(FeatureReleaseRequest $request, string $key, int $entry): JsonResponse
    {
        $operator = $this->operator('manage');
        $this->assertKey($key);

        return $this->validatePolicy(function () use ($request, $key, $entry, $operator): JsonResponse {
            $pending = $this->workflow->restore($key, $entry, $request->validated('reason'), $this->expected($request), (int) $operator->getKey());

            return $this->policyResponse($key, $pending ? 202 : 200);
        });
    }

    public function draft(FeatureReleaseRequest $request, string $key, ?int $rollout = null): JsonResponse
    {
        $operator = $this->operator('manage');
        $this->assertKey($key);

        return $this->validatePolicy(function () use ($request, $key, $rollout, $operator): JsonResponse {
            $this->workflow->draft($key, $rollout, $request->validated('stages'), $request->validated('reason'),
                $this->expected($request), (int) $operator->getKey());

            return $this->policyResponse($key, $rollout === null ? 201 : 200);
        });
    }

    public function transition(FeatureReleaseRequest $request, string $key, int $rollout, string $action): JsonResponse
    {
        $operator = $this->operator(in_array($action, ['approve', 'complete'], true) ? 'approve' : 'manage',
            allowApprover: $action === 'rollback');
        $this->assertKey($key);

        return $this->validatePolicy(function () use ($request, $key, $rollout, $action, $operator): JsonResponse {
            $this->workflow->transition($key, $rollout, $action, $request->validated('reason'),
                $this->expected($request), (int) $operator->getKey(), $this->authorized($operator, 'approve'));

            return $this->policyResponse($key);
        });
    }

    public function complete(FeatureReleaseRequest $request, string $key): JsonResponse
    {
        $operator = $this->operator('manage');
        $this->assertKey($key);

        return $this->validatePolicy(function () use ($request, $key, $operator): JsonResponse {
            $this->workflow->requestCompletion($key, $request->validated('reason'), $this->expected($request), (int) $operator->getKey());

            return $this->policyResponse($key, 202);
        });
    }

    public function emergencyDisable(FeatureReleaseRequest $request, string $key): JsonResponse
    {
        $this->assertKey($key);
        $this->workflow->emergencyDisable($key, $request->validated('reason'), $this->expected($request));

        return $this->policyResponse($key);
    }

    private function validatePolicy(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (ValidationException $exception) {
            return $this->errorResponse($exception->errors(), __('basemodule::app.validation-error-message'), 422);
        }
    }

    private function operator(string $permission, bool $allowApprover = false): Admin
    {
        $operator = auth('admin-api')->user();
        abort_unless($operator instanceof Admin && ($this->authorized($operator, $permission)
            || ($allowApprover && $this->authorized($operator, 'approve'))), 403);

        return $operator;
    }

    private function authorized(Admin $operator, string $permission): bool
    {
        return $operator->hasPermission('settings.feature-releases.'.$permission)
            || (in_array($permission, ['show', 'manage'], true) && $operator->hasPermission('settings.feature-flags.'.$permission))
            || ($permission === 'show' && ($operator->hasPermission('settings.feature-releases.approve')
                || $operator->hasPermission('settings.feature-releases.emergency')));
    }

    private function expected(FeatureReleaseRequest $request): int
    {
        return (int) SettingRevisions::expected($request, required: true);
    }

    private function policyResponse(string $key, int $status = 200): JsonResponse
    {
        return $this->read($key, fn () => $this->successResponse($this->releases->detail($key), '', $status));
    }

    private function read(string $key, callable $response): JsonResponse
    {
        return $this->revisions->read(FeatureReleaseService::revisionGroup($key), null, $response)
            ->header('Cache-Control', 'private, no-store');
    }

    private function assertKey(string $key): void
    {
        abort_unless(ReleaseGateRegistry::gates($key) !== [], 404);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Settings\App\Contracts\FeatureFlagServiceInterface;
use Modules\Settings\App\Http\Requests\Admin\Settings\UpdateFeatureFlagRequest;
use Modules\Settings\App\resources\Admin\FeatureFlag\FeatureFlagCollection;
use Modules\Settings\App\resources\Admin\FeatureFlag\FeatureFlagResource;

/**
 * Feature-flag administration (REQ-032-005). Admin surface only — flags are a
 * platform rollout control, not something a tenant flips for itself.
 */
class FeatureFlagController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected FeatureFlagServiceInterface $featureFlagService
    ) {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:settings.feature-flags.show'])->only(['index']);
        $this->middleware(['permission:settings.feature-flags.manage'])->only(['update']);
    }

    public function index(): JsonResponse
    {
        try {
            $search = trim((string) request()->string('search'));
            $page = $this->featureFlagService->list($search, request()->integer('per_page', 20));

            return $this->successResponse([
                ...ApiPagination::normalize(new FeatureFlagCollection($page)),
                'counts' => $this->featureFlagService->counts($search),
            ]);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Flip a flag platform-wide (no `tenant_id`) or for one tenant.
     */
    public function update(UpdateFeatureFlagRequest $request, string $key): JsonResponse
    {
        try {
            $validated = $request->validated();

            $flag = $this->featureFlagService->set(
                $key,
                (bool) $validated['is_enabled'],
                isset($validated['tenant_id']) ? (int) $validated['tenant_id'] : null,
            );

            return $this->successResponse(
                new FeatureFlagResource($flag),
                __('settings::app.feature-flags.updated-successfully')
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}

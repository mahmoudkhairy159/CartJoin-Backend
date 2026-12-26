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
use Modules\Settings\App\Http\Requests\Admin\Settings\ListFeatureFlagsRequest;
use Modules\Settings\App\Http\Requests\Admin\Settings\UpdateFeatureFlagRequest;
use Modules\Settings\App\resources\Admin\FeatureFlag\FeatureFlagCollection;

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
        $this->middleware(['permission:settings.feature-flags.manage'])->only(['update', 'updatePlatform', 'updateTenant']);
    }

    public function index(ListFeatureFlagsRequest $request): JsonResponse
    {
        try {
            $search = trim((string) $request->validated('search'));
            $page = $this->featureFlagService->list($search, (int) $request->validated('per_page', 20));

            return $this->successResponse([
                ...ApiPagination::normalize(new FeatureFlagCollection($page)),
                'counts' => $this->featureFlagService->counts($search),
            ]);
        } catch (Exception $e) {
            report($e);

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /**
     * Retain the routes so existing clients get a clear retirement response.
     */
    public function update(UpdateFeatureFlagRequest $request, string $key): JsonResponse
    {
        return $this->retired();
    }

    public function updatePlatform(UpdateFeatureFlagRequest $request, string $key): JsonResponse
    {
        return $this->retired();
    }

    public function updateTenant(UpdateFeatureFlagRequest $request, int $tenantId, string $key): JsonResponse
    {
        return $this->retired();
    }

    private function retired(): JsonResponse
    {
        return $this->errorResponse(['code' => 'feature_flag_retired'], __('settings::feature_releases.retired'), 410);
    }
}

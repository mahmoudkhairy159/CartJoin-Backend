<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\CoreConfigServiceInterface;

/**
 * Vendor surface (guard: vendor-api) for reading storefront configuration.
 *
 * REQ-062-003: a vendor admin can read the storefront config through the
 * vendor-api surface, gated by vendor.configs.show. SECURITY: this controller
 * calls CoreConfigServiceInterface::getWebClientConfigs(), which returns ONLY
 * the `general` + `contacts` sections (the storefront allowlist). It must
 * NEVER call getConfigs(), which would return the full admin set including
 * the `credentials` section. CoreConfig is platform-wide (not tenant-scoped).
 */
class CoreConfigController extends Controller
{
    use ApiResponseTrait;

    protected $guard;

    protected array $_config;

    public function __construct(CoreConfigServiceInterface $coreConfigService)
    {
        $this->guard = 'vendor-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->coreConfigService = $coreConfigService;

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:vendor.configs.show'])->only(['index']);
    }

    /**
     * Display the storefront-facing configuration (general + contacts only).
     */
    public function index()
    {
        try {
            // SECURITY: getWebClientConfigs() returns only general + contacts.
            $data = $this->coreConfigService->getWebClientConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}

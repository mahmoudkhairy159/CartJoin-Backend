<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\ColorServiceInterface;
use Modules\Core\App\Http\Requests\ListColorsRequest;
use Modules\Core\App\resources\Tenant\Color\ColorCollection;

class ColorController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected ColorServiceInterface $colorService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:colors.show'])->only(['index']);
    }

    /**
     * Display a listing of the colors.
     */
    public function index(ListColorsRequest $request): JsonResponse
    {
        try {
            $data = $this->colorService->getAll(
                $request->filters(),
                with: ['translations'],
                perPage: (int) $request->validated('per_page', 10),
            );

            return $this->successResponse(new ColorCollection($data));
        } catch (Exception $e) {
            report($e);

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}

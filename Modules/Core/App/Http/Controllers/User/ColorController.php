<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\App\Contracts\ColorServiceInterface;
use Modules\Core\App\resources\User\Color\ColorCollection;

class ColorController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected ColorServiceInterface $colorService
    ) {}

    /**
     * Display a listing of the colors.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->colorService->getAll(
                $request->only(['search', 'title', 'code']),
                with: ['translations'],
                perPage: (int) $request->get('per_page', 10),
            );

            return $this->successResponse(
                new ColorCollection($data),
                __('basemodule::app.retrieved-successfully')
            );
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

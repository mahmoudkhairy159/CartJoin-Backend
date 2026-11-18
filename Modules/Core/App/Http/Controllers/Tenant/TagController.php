<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\TagServiceInterface;
use Modules\Core\App\resources\Tenant\Tag\TagCollection;

class TagController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected TagServiceInterface $tagService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:tags.show'])->only(['index']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->tagService->getAll(
                array_merge($request->only(['search']), ['isActive' => 1]),
                perPage: (int) $request->get('per_page', 10),
            );

            return $this->successResponse(new TagCollection($data));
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

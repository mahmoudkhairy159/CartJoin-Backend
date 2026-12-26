<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\TagServiceInterface;
use Modules\Core\App\Http\Requests\ListTagsRequest;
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
    public function index(ListTagsRequest $request): JsonResponse
    {
        try {
            $data = $this->tagService->getAll(
                $request->filters(),
                perPage: (int) $request->validated('per_page', 10),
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

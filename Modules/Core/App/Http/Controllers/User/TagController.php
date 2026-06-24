<?php

namespace Modules\Core\App\Http\Controllers\User;

use Exception;
use App\Traits\ApiResponseTrait;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\resources\Api\Tag\TagResource;
use Modules\Core\App\Repositories\TagRepository;

class TagController extends Controller
{

    use ApiResponseTrait;


    protected $tagRepository;

    protected $_config;
    protected $guard;

    public function __construct(TagRepository $tagRepository)
    {
        $this->guard = 'user-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);

        if (!core()->isGuestModeAllowed()) {
            $this->middleware('auth:' . $this->guard);
        }
        $this->_config = request('_config');
        $this->tagRepository = $tagRepository;
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $data = $this->tagRepository->filter(request()->all())->whereStatus(1)->get();
            return $this->successResponse(TagResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
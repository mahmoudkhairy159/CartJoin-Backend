<?php

namespace Modules\User\App\Http\Controllers\Driver;

use Exception;
use App\Traits\ApiResponseTrait;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\resources\Driver\User\UserResource;
use Modules\User\App\resources\Driver\User\UserCollection;

class UserController extends Controller
{
    use ApiResponseTrait;


    protected $userService;

    protected $_config;
    protected $guard;

    public function __construct(UserServiceInterface $userService)
    {


        $this->guard = 'driver-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->userService = $userService;
        // permissions
        $this->middleware('auth:' . $this->guard);

    }
    /**Introduction
    Issues
    Changelog
    FAQ

     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $with = [
                'tenant',
                'tenantContract' => function ($query) {
                    $query->select('id', 'code');
                },
            ];
            $withCount = [];
            $selected = [];
            $filters = request()->only(['search', 'status']);
            $perPage = request()->get('per_page', 10);
            $data = $this->userService->getAllActiveUsers($filters, $with, $selected, withCount: $withCount, perPage: $perPage);
            return $this->successResponse(new UserCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }




    /**
     * Show the specified resource.
     */
    public function show($id)
    {
        try {
            $with = [
                'tenant',
                'tenantContract' => function ($query) {
                    $query->select('id', 'code');
                },
                'parents',
            ];
            $withCount = [];
            $selected = [];
            $data = $this->userService->findUser($id, $with, $selected, withCount: $withCount);
            return $this->successResponse(new UserResource($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }





}

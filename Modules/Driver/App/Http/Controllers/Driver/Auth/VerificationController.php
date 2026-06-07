<?php

namespace Modules\Driver\App\Http\Controllers\Driver\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Contracts\DriverServiceInterface;

class VerificationController extends Controller
{
    use ApiResponseTrait;

    protected $driverService;

    protected $_config;

    protected $guard;

    public function __construct(DriverServiceInterface $driverService)
    {
        $this->guard = 'driver-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->driverService = $driverService;
        $this->middleware('auth:'.$this->guard);
    }

    /**
     * Resend the email verification notification.
     */
    public function resend(Request $request)
    {
        return $this->errorResponse([], __('driver::app.auth.verification.disabled'), 404);
    }

    /**
     * Mark the authenticated driver's email address as verified.
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException
     */
    public function verify(Request $request)
    {
        return $this->errorResponse([], __('driver::app.auth.verification.disabled'), 404);
    }
}

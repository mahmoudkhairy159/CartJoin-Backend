<?php

namespace Modules\Driver\App\Http\Controllers\Driver\Auth;

use Exception;
use App\Traits\ApiResponseTrait;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Http\Requests\Driver\Auth\RegisterRequest;
use Modules\Driver\App\Traits\OtpTrait;
use Modules\Driver\App\Contracts\DriverServiceInterface;

class RegisterController extends Controller
{
    use ApiResponseTrait, OtpTrait;


    protected $driverRepository;
    protected $_config;
    protected $guard;
    protected $driverService;

    public function __construct(DriverServiceInterface $driverService)
    {
        $this->guard = 'driver-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->driverService = $driverService;
    }

}

<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Area\App\Contracts\CountryServiceInterface;
use Modules\Area\App\resources\Vendor\Country\CountryCollection;
use Modules\Area\App\resources\Vendor\Country\CountryResource;

class CountryController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected CountryServiceInterface $countryService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->countryService->getAll(
                ['isActive' => 1],
                with: ['translations'],
                selected: ['id', 'code', 'phone_code', 'is_active'],
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new CountryCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $country = $this->countryService->findOneById($id, with: ['translations']);

            return $this->successResponse(new CountryResource($country));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('area::app.countries.not-found'), 404);
        }
    }
}

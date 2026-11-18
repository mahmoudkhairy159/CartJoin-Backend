<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Controllers\User;

use App\Traits\ApiResponseTrait;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Notification\App\Contracts\CustomerMarketingConsentInterface;
use Modules\Notification\App\Http\Requests\User\UpdateMarketingConsentRequest;
use Modules\Notification\App\Http\Resources\User\MarketingConsentResource;

final class MarketingConsentController extends Controller
{
    use ApiResponseTrait;

    public function index(CustomerMarketingConsentInterface $service)
    {
        return $this->successResponse(new MarketingConsentResource($service->preferences((int) Auth::guard('user-api')->id())));
    }

    public function update(UpdateMarketingConsentRequest $request, CustomerMarketingConsentInterface $service)
    {
        $input = $request->validated();

        return $this->successResponse(new MarketingConsentResource($service->set((int) Auth::guard('user-api')->id(), $input['purpose'], $input['channel'], (bool) $input['granted'])));
    }
}

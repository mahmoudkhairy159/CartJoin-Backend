<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\FlashSale\App\Contracts\FlashSaleReminderInterface;

final class FlashSaleReminderController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private FlashSaleReminderInterface $reminders, private TenantContextInterface $context)
    {
        $this->middleware('auth:user-api');
    }

    public function show(int $id): JsonResponse
    {
        return $this->respond($id, null);
    }

    public function store(int $id): JsonResponse
    {
        return $this->respond($id, true);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->respond($id, false);
    }

    private function respond(int $campaign, ?bool $subscribe): JsonResponse
    {
        $tenant = $this->context->id() ?? abort(404);

        return $this->successResponse(['subscribed' => $this->reminders->subscription($tenant, $campaign, (int) auth('user-api')->id(), $subscribe)])
            ->header('Cache-Control', 'private, no-store');
    }
}

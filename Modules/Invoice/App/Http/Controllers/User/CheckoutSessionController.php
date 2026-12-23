<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cart\App\resources\User\Cart\CartResource;
use Modules\Invoice\App\Contracts\CheckoutSessionInterface;
use Modules\Invoice\App\Exceptions\CheckoutValidationException;
use Modules\Invoice\App\Http\Requests\User\Checkout\CheckoutSessionRequest;

final class CheckoutSessionController
{
    use ApiResponseTrait;

    public function __construct(private readonly CheckoutSessionInterface $sessions, private readonly TenantContextInterface $context) {}

    public function recover(Request $request, ?string $checkout = null): JsonResponse
    {
        return $this->successResponse($this->sessions->recover(
            (int) $this->context->id(), (int) auth('user-api')->id(), $request->attributes->get('guest.shopping'), $checkout,
        ))->header('Cache-Control', 'private, no-store');
    }

    public function start(CheckoutSessionRequest $request, ?string $checkout = null): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key', '');
        if (trim($key) === '' || mb_strlen($key) > 255) {
            $message = __('invoice::app.checkout.idempotency-key-'.(trim($key) === '' ? 'required' : 'too-long'));

            return $this->errorResponse(['idempotency_key' => [$message]], $message, 422);
        }
        $tenant = (int) $this->context->id();
        $buyer = (int) auth('user-api')->id();
        $guest = $request->attributes->get('guest.shopping');
        try {
            $result = $checkout === null
                ? $this->sessions->start($tenant, $buyer, $guest, $key, $request->validated())
                : new CartResource($this->sessions->buyAgain($tenant, $buyer, $guest, $checkout, $key, $request->validated()));

            return $this->successResponse($result)->header('Cache-Control', 'private, no-store');
        } catch (CheckoutValidationException $e) {
            return $this->errorResponse($e->errors, $e->getMessage(), $e->getCode());
        }
    }
}

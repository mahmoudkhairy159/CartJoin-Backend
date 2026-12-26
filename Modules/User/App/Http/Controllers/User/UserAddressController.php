<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\User\App\Contracts\UserAddressServiceInterface;
use Modules\User\App\Http\Requests\User\UserAddress\StoreUserAddressRequest;
use Modules\User\App\Http\Requests\User\UserAddress\UpdateUserAddressRequest;
use Modules\User\App\resources\User\UserAddress\UserAddressCollection;
use Modules\User\App\resources\User\UserAddress\UserAddressResource;

class UserAddressController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    private const AREA_RELATIONS = ['country.translations', 'state.translations', 'city.translations'];

    public function __construct(
        protected UserAddressServiceInterface $userAddressService,
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
    }

    /**
     * Resolve the authenticated customer's id — the owner scope for every
     * address query. Never taken from the request body (Constitution Principle I).
     */
    protected function ownerId(): int
    {
        return (int) Auth::guard($this->guard)->id();
    }

    /**
     * Map a not-found/ownership failure to a 404 (never 403), so a foreign
     * address id cannot be used to enumerate other customers' addresses.
     */
    protected function handleNotFound(Exception $e): JsonResponse
    {
        if ($e instanceof ModelNotFoundException || str_contains(strtolower($e->getMessage()), 'not found')) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        }

        return $this->errorResponse(
            [$e->getMessage() ?? ''],
            __('basemodule::app.something-went-wrong'),
            500,
        );
    }

    /**
     * GET /me/addresses — list the authenticated customer's own addresses.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $addresses = $this->userAddressService->listForUser(
                $this->ownerId(),
                $request->only(['search', 'type']),
                with: self::AREA_RELATIONS,
                perPage: (int) $request->get('per_page', 15),
            );

            return $this->successResponse(new UserAddressCollection($addresses));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage() ?? ''],
                __('basemodule::app.something-went-wrong'),
                500,
            );
        }
    }

    /**
     * POST /me/addresses — create a new address for the authenticated customer.
     */
    public function store(StoreUserAddressRequest $request): JsonResponse
    {
        try {
            $address = $this->userAddressService->createForUser(
                $this->ownerId(),
                $request->validated(),
            );

            return $this->successResponse(
                new UserAddressResource($address->load(self::AREA_RELATIONS)),
                __('user::app.users.addresses.created-successfully'),
                201,
            );
        } catch (Exception $e) {
            return $this->handleNotFound($e);
        }
    }

    /**
     * GET /me/addresses/{id} — show one of the authenticated customer's
     * addresses; a foreign id resolves to 404.
     */
    public function show(int $id): JsonResponse
    {
        try {
            $address = $this->userAddressService->findOneForUser($this->ownerId(), $id, self::AREA_RELATIONS);

            return $this->successResponse(new UserAddressResource($address));
        } catch (Exception $e) {
            return $this->handleNotFound($e);
        }
    }

    /**
     * PUT /me/addresses/{id} — update one of the authenticated customer's
     * addresses; a foreign id resolves to 404.
     */
    public function update(UpdateUserAddressRequest $request, int $id): JsonResponse
    {
        try {
            $address = $this->userAddressService->updateForUser(
                $this->ownerId(),
                $id,
                $request->validated(),
            );

            return $this->successResponse(
                new UserAddressResource($address->load(self::AREA_RELATIONS)),
                __('user::app.users.addresses.updated-successfully'),
            );
        } catch (ValidationException $e) {
            return $this->errorResponse($e->errors(), __('basemodule::app.validation-error-message'), 422);
        } catch (Exception $e) {
            return $this->handleNotFound($e);
        }
    }

    /**
     * DELETE /me/addresses/{id} — delete one of the authenticated customer's
     * addresses, clearing any default pointer that referenced it. A foreign id
     * resolves to 404.
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $this->userAddressService->deleteForUser($this->ownerId(), $id);

            return $this->messageResponse(
                __('user::app.users.addresses.deleted-successfully'),
                true,
                200,
            );
        } catch (Exception $e) {
            return $this->handleNotFound($e);
        }
    }

    /**
     * POST /me/addresses/{id}/set-default-shipping — set a default shipping
     * address (REQ-029-002).
     */
    public function setDefaultShipping(int $id): JsonResponse
    {
        try {
            $address = $this->userAddressService->setDefaultShipping($this->ownerId(), $id);

            return $this->successResponse(
                new UserAddressResource($address->load(self::AREA_RELATIONS)),
                __('user::app.users.addresses.default-shipping-set'),
            );
        } catch (Exception $e) {
            return $this->handleNotFound($e);
        }
    }

    /**
     * POST /me/addresses/{id}/set-default-billing — set a default billing
     * address (REQ-029-002).
     */
    public function setDefaultBilling(int $id): JsonResponse
    {
        try {
            $address = $this->userAddressService->setDefaultBilling($this->ownerId(), $id);

            return $this->successResponse(
                new UserAddressResource($address->load(self::AREA_RELATIONS)),
                __('user::app.users.addresses.default-billing-set'),
            );
        } catch (Exception $e) {
            return $this->handleNotFound($e);
        }
    }
}

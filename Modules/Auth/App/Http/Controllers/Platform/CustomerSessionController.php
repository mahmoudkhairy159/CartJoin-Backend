<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\App\Contracts\User\AuthServiceInterface;
use Modules\Auth\App\Http\Requests\User\ListCustomerSessionsRequest;
use Modules\Auth\App\Http\Requests\User\LoginRequest;

final class CustomerSessionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly AuthServiceInterface $auth) {}

    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $session = $this->auth->loginToPlatform($request->validated());
        } catch (\Exception $exception) {
            if (! in_array($exception->getCode(), [400, 401, 403, 428, 429], true)) {
                throw $exception;
            }

            return $this->errorResponse([], __('auth::app.user.login.invalid_credentials'), $exception->getCode());
        }

        return $this->successResponse([
            'name' => $session['user']->name,
            'token' => $session['token'],
            'expires_in_minutes' => $session['expires_in_minutes'],
        ])->header('Cache-Control', 'no-store');
    }

    public function show(): JsonResponse
    {
        return $this->successResponse(['name' => $this->auth->getAuthenticatedUser()->name])
            ->header('Cache-Control', 'no-store');
    }

    public function destroy(): JsonResponse
    {
        $this->auth->logout();

        return $this->messageResponse(__('auth::app.user.logout.success'), true);
    }

    public function destroyAll(Request $request): JsonResponse
    {
        $user = $request->user('user-api');
        $this->auth->logoutEverywhere((int) $user->id, (int) $user->token_version);

        return $this->messageResponse(__('auth::app.user.logout.success'), true);
    }

    public function index(ListCustomerSessionsRequest $request): JsonResponse
    {
        return $this->successResponse($this->auth->sessions($request->user('user-api'), (int) $request->validated('page', 1)))
            ->header('Cache-Control', 'no-store');
    }

    public function revoke(Request $request, int $session): JsonResponse
    {
        return $this->successResponse(['current' => $this->auth->revokeSession($request->user('user-api'), $session)]);
    }
}

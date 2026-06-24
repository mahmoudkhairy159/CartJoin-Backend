<?php

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use App\Traits\UploadFileTrait;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Modules\Tenant\App\Http\Requests\Tenant\Auth\TenantAdminLoginRequest;
use Modules\Tenant\App\Http\Requests\Tenant\Auth\UpdateTenantAdminPasswordRequest;
use Modules\Tenant\App\Http\Requests\Tenant\TenantAdmin\UpdateTenantAdminFcmTokenRequest;
use Modules\Tenant\App\Http\Requests\Tenant\TenantAdmin\UpdateTenantAdminRequest;
use Modules\Tenant\App\Models\TenantAdmin;
use Modules\Tenant\App\Repositories\TenantAdminRepository;
use Modules\Tenant\App\resources\Tenant\TenantAdmin\TenantAdminResource;

class AuthController extends Controller
{
    use ApiResponseTrait, UploadFileTrait;

    /**
     * Contains current guard
     *
     * @var string
     */
    protected $guard;

    protected $tenantAdminRepository;

    /**
     * Contains route related configuration
     *
     * @var array
     */
    protected $_config;

    public function __construct(TenantAdminRepository $tenantAdminRepository)
    {

        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);

        $this->_config = request('_config');

        $this->tenantAdminRepository = $tenantAdminRepository;

        $this->middleware('auth:'.$this->guard)->except('create');
    }

    /**
     * @return JsonResponse
     */
    public function create(TenantAdminLoginRequest $request)
    {
        try {
            $credentials = $request->only(['identity', 'password']);
            // Find Tenant User by email
            $tenantAdmin = $this->tenantAdminRepository->findByIdentity($credentials['identity']);

            // Check if Tenant User exists
            if ($tenantAdmin) {
                // Check if Tenant User is blocked
                if ($tenantAdmin->blocked) {
                    return $this->errorResponse(
                        [],
                        __('tenant::app.tenant.auth.account-blocked'),
                        400
                    );
                }
                // Check if Tenant User is deleted
                if ($tenantAdmin->deleted_by_user_at) {
                    $message = __('tenant::app.tenant.delete-account-message');
                    Auth::guard($this->guard)->logout();

                    return $this->errorResponse(
                        [],
                        $message,
                        400
                    );
                }
                $lastFailedLogin = Carbon::parse($tenantAdmin->last_failed_login_at);

                // Check if the Tenant User has exceeded login attempts
                if ($tenantAdmin->login_attempts >= 3 && ! $tenantAdmin->blocked && $lastFailedLogin->diffInRealMinutes(Carbon::now()) < 5) {
                    return $this->errorResponse(
                        [],
                        __('tenant::app.tenant.auth.account-temporarily-blocked'),
                        429
                    );
                }
            }

            // Prepare credentials for authentication
            $authCredentials = [
                'email' => $tenantAdmin ? $tenantAdmin->email : $request->identity,
                'password' => $credentials['password'],
            ];
            // Attempt login
            if (! $jwtToken = auth()->guard($this->guard)->attempt($authCredentials)) {
                // Increment login attempts
                if ($tenantAdmin) {
                    $tenantAdmin->increment('login_attempts');
                    $tenantAdmin->last_failed_login_at = now();

                    // Block the admin if they exceed 5 attempts
                    if ($tenantAdmin->login_attempts >= 5) {
                        $tenantAdmin->blocked = 1;
                    }

                    $tenantAdmin->save();
                }

                return $this->errorResponse(
                    [],
                    __('tenant::app.tenant.auth.invalid-credentials'),
                    401
                );
            }

            // Reset login attempts on successful login
            $tenantAdmin->update([
                'login_attempts' => 0,
                'last_failed_login_at' => null,
            ]);

            // Check if Tenant User is inactive or blocked
            if (! $tenantAdmin->is_active || $tenantAdmin->blocked) {
                $message = $tenantAdmin->blocked ? __('tenant::app.tenant.auth.account-blocked') : __('tenant::app.tenant.auth.account-inactive');
                auth()->guard($this->guard)->logout();

                return $this->errorResponse(
                    [],
                    $message,
                    400
                );
            }
            // Return successful response
            $data = [
                'user' => (new TenantAdminResource($tenantAdmin->load(['role', 'tenant', 'workingDays', 'dayOff']))),
                'token' => $jwtToken,
                'expires_in_minutes' => Auth::factory()->getTTL(),
            ];

            return $this->successResponse(
                $data,
                __('tenant::app.tenant.auth.login-successful'),
                201
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function get()
    {
        try {
            $tenantAdmin = auth($this->guard)->user()->load(['role']);

            return $this->successResponse(
                (new TenantAdminResource($tenantAdmin)),
                __('tenant::app.tenant.auth.login-successful'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function update(UpdateTenantAdminRequest $request)
    {
        try {
            $tenantAdmin = auth($this->guard)->user();
            $data = $request->validated();
            if (isset($data['old_password'])) {
                if (! Hash::check($data['old_password'], $tenantAdmin->password)) {
                    return $this->errorResponse(
                        [],
                        __('tenant::app.tenant.auth.old-password-incorrect'),
                        401
                    );
                }
            }
            if (! isset($data['password']) || ! $data['password']) {
                unset($data['password']);
            }
            if (isset($data['blocked']) && $data['blocked'] == 0) {
                $data['login_attempts'] = 0;
            }

            if (request()->hasFile('image')) {
                // Delete old image if exists
                if ($tenantAdmin->image) {
                    $this->deleteFile($tenantAdmin->image);
                }
                // Upload new image
                $data['image'] = $this->uploadFile(request()->file('image'), TenantAdmin::FILES_DIRECTORY);
            }

            $updatedTenantAdmin = $this->tenantAdminRepository->update($data, $tenantAdmin->id);

            return $this->successResponse(
                new TenantAdminResource($updatedTenantAdmin->load(['role', 'tenant', 'workingDays', 'dayOff'])),
                __('tenant::app.tenant.auth.profile-updated'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function updatePassword(UpdateTenantAdminPasswordRequest $request)
    {
        $tenantAdmin = auth($this->guard)->user();
        $data = $request->all();
        if (isset($data['old_password'])) {
            if (! Hash::check($data['old_password'], $tenantAdmin->password)) {
                return $this->errorResponse(
                    [],
                    __('tenant::app.tenant.auth.old-password-incorrect'),
                    401
                );
            }
        }
        $updatedTenantAdmin = $this->tenantAdminRepository->updatePassword($tenantAdmin, $data['password']);

        return $this->successResponse(
            __('tenant::app.tenant.auth.password-updated')
        );
    }

    public function destroy()
    {
        try {
            auth()->guard($this->guard)->logout();

            return $this->messageResponse(
                __('tenant::app.tenant.auth.logout-successful'),
                true,
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Refresh a token.
     *
     * @return JsonResponse
     */
    public function refresh()
    {
        try {

            $data = [
                'token' => auth($this->guard)->refresh(),
                'expires_in_minutes' => Auth::factory()->getTTL(),
            ];

            return $this->successResponse(
                $data,
                __('tenant::app.tenant.auth.token-refreshed'),
                201
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function setFcmToken(UpdateTenantAdminFcmTokenRequest $request)
    {
        try {
            $data = $request->validated();
            $updated = $this->tenantAdminRepository->setTenantAdminFcmToken($data);
            if ($updated) {
                return $this->messageResponse(
                    __('tenant::app.tenant_users.fcm-token-updated-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('tenant::app.tenant_users.fcm-token-updated-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function getTestToken()
    {
        try {
            $tenantAdmin = $this->tenantAdminRepository->first();
            $token = auth($this->guard)->fromUser($tenantAdmin);

            return $this->successResponse(

                [
                    'token' => $token,
                    'tenantAdmin' => new TenantAdminResource($tenantAdmin),
                ],
                __('tenant::app.tenant.auth.test-token-generated'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Delete tenant admin account
     *
     * @return JsonResponse
     */
    public function deleteAccount()
    {
        try {
            $id = auth()->guard($this->guard)->id();
            $deleted = $this->tenantAdminRepository->deleteTenantAdminAccount($id);
            if ($deleted) {
                auth()->guard($this->guard)->logout();

                return $this->messageResponse(
                    __('tenant::app.tenant.delete-account-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('tenant::app.tenant.delete-account-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}

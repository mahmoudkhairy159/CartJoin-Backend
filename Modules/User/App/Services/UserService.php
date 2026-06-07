<?php

namespace Modules\User\App\Services;

use App\Support\ImportPreviewResponse;
use App\Support\PhoneNormalizer;
use App\Traits\UploadFileTrait;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Core\App\Repositories\CoreConfigRepository;
use Modules\User\App\Contracts\OtpServiceInterface;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Enums\OtpPurpose;
use Modules\User\App\Http\Requests\Api\Auth\ResetPasswordRequest;
use Modules\User\App\Imports\UsersImportPreview;
use Modules\User\App\Models\User;
use Modules\User\App\Notifications\SendUserOtpNotification;
use Modules\User\App\Repositories\UserRepository;
use Modules\User\App\resources\Api\User\UserResource;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class UserService implements UserServiceInterface
{
    use UploadFileTrait;

    private string $guard = 'user-api';

    public function __construct(
        protected UserRepository $userRepository,
        protected CoreConfigRepository $coreConfigRepository
    ) {}

    /**
     * Get all drivers with filtering and pagination
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getAllUsers(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->userRepository->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)->paginate($perPage);
    }

    /**
     * Get user route shifts with filtering and pagination
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getUserRoutShifts(int $userId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->userRepository->getUserRoutShifts($userId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)->paginate($perPage);
    }

    /**
     * Get all tenant users with filtering and pagination
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->userRepository->getAllTenantUsers($tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)->paginate($perPage);
    }

    /**
     * Get all active drivers with filtering and pagination
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getAllActiveUsers(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = 'created_at', string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->userRepository->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)->paginate($perPage);
    }

    /**
     * Find group by ID
     *
     * @return User|null
     */
    public function findUser($id, array $with = [], array $selected = [], array $withCount = [])
    {
        // Note: The ActiveScope will automatically filter by status=1 for user-api and driver-api guards
        // For admin-api, we can see all groups regardless of status
        return $this->userRepository->getOneById($id, $with, $selected, $withCount);
    }

    /**
     * Update user image
     *
     * @return User
     */
    public function updateUserImage(int $id, array $data)
    {
        return $this->userRepository->updateUserImage($id, $data);
    }

    /**
     * Update user language preference
     *
     * @return User
     */
    public function updateUserLanguage(int $id, array $data)
    {
        return $this->userRepository->updateUserLanguage($id, $data);
    }

    /**
     * Delete user
     *
     * @return bool
     */
    public function deleteOne(int $id)
    {
        return $this->userRepository->deleteOne($id);
    }

    /**
     * Set FCM token for user
     *
     * @return mixed
     */
    public function setFcmToken(array $data)
    {
        return $this->userRepository->setFcmToken($data);
    }

    /**
     * Get user notification settings
     *
     * @param  User  $user
     * @return mixed
     */
    public function getUserNotificationSettings($user)
    {
        return $this->userRepository->getUserNotificationSettings($user);
    }

    /**
     * Update user notification settings
     *
     * @param  User  $user
     * @return mixed
     */
    public function updateUserNotificationSettings($user, array $data)
    {
        return $this->userRepository->updateUserNotificationSettings($user, $data);
    }

    /**
     * Update user last login timestamp
     *
     * @param  User  $user
     * @return void
     */
    public function updateUserLastLoginAt($user)
    {
        return $this->userRepository->updateUserLastLoginAt($user);
    }

    /**
     * Toggle user status
     *
     * @return User
     */
    public function toggleUserStatus(int $id)
    {
        return $this->userRepository->toggleUserStatus($id);
    }

    /**
     * Get users by bucket ID
     *
     * @param  int  $bucketId
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getUsersByBucketId($bucketId)
    {
        return $this->userRepository->getUsersByBucketId($bucketId);
    }

    /**
     * Verify user account
     *
     * @param  int  $userId
     * @return bool
     */
    public function verify($userId)
    {
        return $this->userRepository->verify($userId);
    }

    /**
     * Update user password
     *
     * @param  string  $password
     * @return bool
     */
    public function updatePassword(User $user, $password)
    {
        return $this->userRepository->updatePassword($user, $password);
    }

    /**
     * Get first user
     *
     * @return User|null
     */
    public function first()
    {
        return $this->userRepository->first();
    }

    /**
     * Update user
     *
     * @return User
     */
    public function update(array $data, int $id)
    {
        if (! isset($data['password']) || ! $data['password']) {
            unset($data['password']);
        }

        if (isset($data['phone'])) {
            $normalizedPhone = PhoneNormalizer::normalizePhone($data['phone']);
            $data['phone'] = $normalizedPhone;
            $data['normalized_phone'] = $normalizedPhone;
        }

        return $this->userRepository->updateOne($data, $id);
    }

    /**
     * Find user by email
     *
     * @return User|null
     */
    public function findByEmail(string $email)
    {
        return $this->userRepository->where('email', $email)->first();
    }

    /**
     * Filter users
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function filter(array $filters)
    {
        return $this->userRepository->filter($filters);
    }

    /**
     * Create user
     *
     * @return User
     */
    public function create(array $data)
    {
        // Generate username if not provided
        if (empty($data['username'])) {
            $data['username'] = $this->generateUniqueUsername($data['name']);
        }

        if (isset($data['phone'])) {
            $normalizedPhone = PhoneNormalizer::normalizePhone($data['phone']);
            $data['phone'] = $normalizedPhone;
            $data['normalized_phone'] = $normalizedPhone;
        }

        return $this->userRepository->createOne($data);
    }

    /**
     * Find user by ID
     *
     * @return User|null
     */
    public function find(int $id)
    {
        return $this->userRepository->find($id);
    }

    /**
     * Delete user
     *
     * @return bool
     */
    public function delete(int $id)
    {
        return $this->userRepository->delete($id);
    }

    /**
     * Delete user account (self-delete: sets deleted_by_user_at).
     */
    public function deleteUserAccount(int $id): bool
    {
        $user = $this->userRepository->find($id);
        if (! $user) {
            return false;
        }
        $user->update(['deleted_by_user_at' => now()]);

        return true;
    }

    /**
     * Handle user login, authentication, and token generation
     */
    public function login(array $credentials): array
    {
        try {
            $identity = (string) ($credentials['identity'] ?? '');
            $normalizedPhone = PhoneNormalizer::normalizePhone($identity);
            $phoneLoginEnabled = (bool) config('user_auth.user.phone_login_enabled', true);
            $dualLoginEnabled = (bool) config('user_auth.user.dual_login_enabled', true);

            $lookupIdentity = $normalizedPhone ?? $identity;
            $user = $this->userRepository->findByIdentity($lookupIdentity);

            // Check if user exists, validate status, and eager-load relations
            if ($user) {
                $this->validateUserForLogin($user);

                $user->load(
                    'tenant',
                    'children',
                    'tenantContract.branches',
                    'tenantContract.transportationContractVehicleTypes.vehicleModel.brand',
                    'tenantContract.specialContractVehicleTypes.vehicleModel.brand',
                    'tenantContract.dynamicContractVehicleTypes.vehicleModel.brand',
                    'tenantContract.additionalRequests.translations',
                );
                $user->loadCount('children');
            }

            if (! $user) {
                throw new Exception('Invalid identity or password', 401);
            }

            if ($phoneLoginEnabled && ! $dualLoginEnabled && $normalizedPhone === null) {
                throw new Exception('Invalid identity or password', 401);
            }

            $authCredentials = ['password' => $credentials['password']];
            if ($phoneLoginEnabled && $normalizedPhone !== null) {
                $authCredentials['phone'] = $normalizedPhone;
            } else {
                $authCredentials['email'] = $user->email;
            }

            if (! $jwtToken = Auth::guard($this->guard)->attempt($authCredentials)) {
                $this->handleFailedLogin($user);
                throw new Exception('Invalid identity or password', 401);
            }

            // Reset login attempts on successful login
            if ($user) {
                $this->userRepository->resetLoginAttempts($user->id);
                $user->last_login_at = now();
                $user->save();
            }

            // Check if driver is inactive or blocked after successful authentication
            $this->validateUserStatus($user);

            // phone_verified_at may be null for legacy/seeded accounts; allow login without OTP flow.

            return [
                'success' => true,
                'data' => [
                    'user' => new UserResource($user),
                    'token' => $jwtToken,
                    'expires_in_minutes' => Auth::factory()->getTTL(),
                    'verification_needed' => false,
                ],
                'message' => __('user::app.auth.login.logged_in_successfully'),
                'status' => 200,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'data' => [],
                'message' => $e->getMessage(),
                'status' => $e->getCode() ?: 500,
            ];
        }
    }

    /**
     * Validate user for login attempt
     *
     * @throws Exception
     */
    private function validateUserForLogin(User $user): void
    {
        // Check if user is blocked
        if ($user->blocked) {
            throw new Exception('Your Account Has Been Blocked', 400);
        } elseif ($user->deleted_by_user_at) {
            $message = __('user::app.auth.deleted-account-message');
            Auth::guard($this->guard)->logout();

            throw new Exception($message, 400);
        }

        // // Check login attempts and temporary block
        // if ($user->last_failed_login_at) {
        //     $lastFailedLogin = Carbon::parse($user->last_failed_login_at);

        //     if (
        //         $user->login_attempts >= 20 &&
        //         ! $user->blocked &&
        //         $lastFailedLogin->diffInRealMinutes(Carbon::now()) < 30
        //     ) {
        //         throw new Exception(
        //             'Your account is temporarily blocked due to multiple failed login attempts. Please Try after 5 Minutes.',
        //             429
        //         );
        //     }
        // }

    }

    /**
     * Handle failed login attempt
     */
    private function handleFailedLogin(?User $user): void
    {
        if ($user) {
            $user->increment('login_attempts');
            $user->last_failed_login_at = now();

            // Block the user if they exceed 5 attempts
            // if ($user->login_attempts >= 5) {
            //     $user->blocked = 1;
            // }

            $user->save();
        }
    }

    /**
     * Validate user status after authentication
     *
     * @throws Exception
     */
    private function validateUserStatus(User $user): void
    {
        if ($user->blocked) {
            Auth::guard($this->guard)->logout();
            throw new Exception('Your Account Has Been Blocked', 400);
        }

        if (! $user->status && $user->phone_verified_at) {
            $message = $user->blocked ? 'Your Account Has Been Blocked' : 'Your Account Is Inactive';
            Auth::guard($this->guard)->logout();
            throw new Exception($message, 400);
        }
    }

    /**
     * Reset user password using OTP code
     *
     * @return array
     */
    public function resetPassword(ResetPasswordRequest $request)
    {
        try {
            $otpCode = $request->code;
            $identity = trim((string) $request->identity);
            $isEmail = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
            $normalizedPhone = $isEmail ? null : PhoneNormalizer::normalizePhone($identity);

            $user = $isEmail
                ? $this->userRepository->where('email', $identity)->first()
                : ($normalizedPhone ? $this->userRepository->findByPhone($normalizedPhone) : null);
            if (! $user) {
                return [
                    'success' => false,
                    'data' => [],
                    'message' => __('user::app.auth.reset-password.user-not-found'),
                    'status' => 404,
                ];
            }
            $isValidOtp = app(OtpServiceInterface::class)->verifyOtp(
                $user->id,
                $otpCode,
                OtpPurpose::PasswordReset->value,
                $isEmail ? null : $normalizedPhone
            );
            if (! $isValidOtp) {
                return [
                    'success' => false,
                    'data' => [],
                    'message' => __('user::app.auth.verification.invalid_otp'),
                    'status' => 400,
                ];
            }
            $updated = $this->userRepository->updatePassword($user, $request->password);
            if ($updated) {
                app(OtpServiceInterface::class)->deleteAllByUserId($user->id);

                return [
                    'success' => true,
                    'data' => [],
                    'message' => __('user::app.auth.reset-password.reset-successfully'),
                    'status' => 200,
                ];
            } else {
                return [
                    'success' => false,
                    'data' => [],
                    'message' => __('user::app.auth.reset-password.reset-failed'),
                    'status' => 400,
                ];
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'data' => [$e->getMessage()],
                'message' => __('app.something-went-wrong'),
                'status' => 500,
            ];
        }
    }

    /**
     * Verify OTP code for user
     *
     * @param  array  $data  (expects 'email' and 'code')
     * @return array
     */
    public function verifyOtp(array $data)
    {
        try {
            $identity = trim((string) ($data['identity'] ?? $data['phone'] ?? ''));
            $isEmail = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
            $normalizedPhone = $isEmail ? null : PhoneNormalizer::normalizePhone($identity);

            $user = $isEmail
                ? $this->userRepository->where('email', $identity)->first()
                : ($normalizedPhone ? $this->userRepository->findByPhone($normalizedPhone) : null);
            if (! $user) {
                return [
                    'success' => false,
                    'data' => [],
                    'message' => __('user::app.auth.reset-password.user-not-found'),
                    'status' => 404,
                ];
            }
            $isValidOtp = app(OtpServiceInterface::class)->checkOtp(
                $user->id,
                (string) $data['code'],
                OtpPurpose::PasswordReset->value,
                $isEmail ? null : $normalizedPhone
            );
            if (! $isValidOtp) {
                return [
                    'success' => false,
                    'data' => [],
                    'message' => __('user::app.auth.otp.invalid_otp'),
                    'status' => 400,
                ];
            }

            return [
                'success' => true,
                'data' => [],
                'message' => __('user::app.auth.otp.valid_otp'),
                'status' => 200,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'data' => [$e->getMessage()],
                'message' => __('app.something-went-wrong'),
                'status' => 500,
            ];
        }
    }

    public function requestPhoneChange(User $user, string $phone): bool
    {
        return false;

        $normalizedPhone = PhoneNormalizer::normalizePhone($phone);
        if (! $normalizedPhone) {
            return false;
        }

        $phoneTaken = User::query()
            ->where('id', '!=', $user->id)
            ->where(function ($query) use ($normalizedPhone) {
                $query->where('phone', $normalizedPhone)->orWhere('normalized_phone', $normalizedPhone);
            })
            ->exists();

        if ($phoneTaken) {
            return false;
        }

        $user->update([
            'pending_phone' => $normalizedPhone,
            'pending_phone_requested_at' => now(),
        ]);

        $otp = app(OtpServiceInterface::class)->issueOtp(
            $user->id,
            OtpPurpose::PhoneChange->value,
            $normalizedPhone
        );
        if ($otp) {
            $user->notify(new SendUserOtpNotification($otp->otp, $normalizedPhone));
        }

        return true;
    }

    public function confirmPhoneChange(User $user, string $otpCode): bool
    {
        return false;

        if (! $user->pending_phone) {
            return false;
        }

        $verified = app(OtpServiceInterface::class)->verifyOtp(
            $user->id,
            $otpCode,
            OtpPurpose::PhoneChange->value,
            $user->pending_phone
        );

        if (! $verified) {
            return false;
        }

        $user->update([
            'phone' => $user->pending_phone,
            'normalized_phone' => $user->pending_phone,
            'phone_verified_at' => now(),
            'verified_at' => $user->verified_at ?: now(),
            'pending_phone' => null,
            'pending_phone_requested_at' => null,
        ]);

        return true;
    }

    /**
     * Social login or register with provider
     *
     * @return array
     */
    public function socialLoginOrRegister(string $provider, string $providerToken, array $deviceData = [])
    {
        try {
            // 1. Validate provider token and get user info from provider
            $socialUser = $this->validateProviderTokenAndGetUser($provider, $providerToken);
            if (! $socialUser) {
                return [
                    'success' => false,
                    'data' => [],
                    'message' => __('user::app.auth.social.invalid_token'),
                    'status' => 401,
                ];
            }
            // 2. Find or create user by email
            $user = User::where('email', $socialUser['email'])->first();
            if (! $user) {
                $user = User::create([
                    'name' => $socialUser['name'] ?? $socialUser['nickname'] ?? $socialUser['email'],
                    'email' => $socialUser['email'],
                    'password' => Str::random(16),
                    'avatar' => $socialUser['avatar'] ?? null,
                ]);
            }

            $normalizedPhone = PhoneNormalizer::normalizePhone($deviceData['phone'] ?? null);
            if ($normalizedPhone && (! $user->phone || $user->phone === $normalizedPhone)) {
                $user->phone = $normalizedPhone;
                $user->normalized_phone = $normalizedPhone;
                $user->phone_verified_at = now();
                if (! $user->verified_at) {
                    $user->verified_at = now();
                }
                $user->save();
            }
            // 3. Link provider to user (update or create)
            $user->authProviders()->updateOrCreate(
                [
                    'provider' => $provider,
                    'provider_id' => $socialUser['id'],
                ],
                [
                    'provider_email' => $socialUser['email'],
                    'provider_token' => $providerToken,
                    'provider_avatar' => $socialUser['avatar'] ?? null,
                ]
            );
            // 4. Generate JWT token
            $jwtToken = JWTAuth::fromUser($user);

            // 5. Optionally update device info, etc.
            // ...
            // 6. Return user and token
            return [
                'success' => true,
                'data' => [
                    'user' => new UserResource($user),
                    'token' => $jwtToken,
                    'expires_in_minutes' => Auth::factory()->getTTL(),
                    'requires_phone' => ! $user->phone || ((bool) config('user_auth.user.social_phone_enforcement_enabled', true) && ! $user->phone_verified_at),
                ],
                'message' => __('user::app.auth.login.logged_in_successfully'),
                'status' => 200,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'data' => [$e->getMessage()],
                'message' => __('app.something-went-wrong'),
                'status' => 500,
            ];
        }
    }

    /**
     * Validate provider token and get user info from provider
     *
     * @return array|null
     */
    private function validateProviderTokenAndGetUser(string $provider, string $providerToken)
    {
        try {
            $socialUser = Socialite::driver($provider)->stateless()->userFromToken($providerToken);

            return [
                'id' => $socialUser->getId(),
                'email' => $socialUser->getEmail(),
                'name' => $socialUser->getName(),
                'nickname' => $socialUser->getNickname(),
                'avatar' => $socialUser->getAvatar(),
            ];
        } catch (\Exception $e) {
            return null;
        }
    }

    private function generateOtp($length = 6)
    {
        return rand(pow(10, $length - 1), pow(10, $length) - 1);
    }

    private function generateOtpExpiryDateTime($minutes = 5)
    {
        return now()->addMinutes($minutes);
    }

    /**
     * Export users directly and return file download
     *
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|array
     */
    public function exportUsers(array $filters = [], int $chunkSize = 1000)
    {
        try {
            // Get estimated count for the export
            $estimatedCount = $this->userRepository->getUsersCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('user::app.export.no_users_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new \Modules\User\App\Exports\UsersExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'users_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            // Return direct download
            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('user::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Dispatch import users job
     */
    public function importUsers(\Illuminate\Http\UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array
    {
        try {
            // Validate file type
            $allowedExtensions = ['xlsx', 'xls', 'csv'];
            $fileExtension = $file->getClientOriginalExtension();

            if (! in_array(strtolower($fileExtension), $allowedExtensions)) {
                return [
                    'success' => false,
                    'message' => __('user::app.import.invalid_file_type'),
                    'errors' => ['file' => ['Only Excel and CSV files are allowed']],
                ];
            }

            // Validate file size (max 10MB)
            $maxSize = 10 * 1024 * 1024; // 10MB in bytes
            if ($file->getSize() > $maxSize) {
                return [
                    'success' => false,
                    'message' => __('user::app.import.file_too_large'),
                    'errors' => ['file' => ['File size must not exceed 10MB']],
                ];
            }

            $filePath = $this->uploadFile($file, 'user_imports', 'local');

            if (! $filePath) {
                return [
                    'success' => false,
                    'message' => __('user::app.import.failed_to_upload'),
                    'errors' => ['file' => ['Failed to store uploaded file']],
                ];
            }

            // Generate a unique job ID
            $jobId = \Illuminate\Support\Str::uuid()->toString();

            // Dispatch the import job
            $job = \Modules\User\App\Jobs\ImportUsersJob::dispatch($filePath, $chunkSize, $jobId, $tenantId, $override);

            return [
                'success' => true,
                'message' => __('user::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('user::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    public function validateImportUsers(UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array
    {
        try {
            $allowedExtensions = ['xlsx', 'xls', 'csv'];
            $fileExtension = $file->getClientOriginalExtension();

            if (! in_array(strtolower($fileExtension), $allowedExtensions)) {
                return [
                    'success' => false,
                    'message' => __('user::app.import.invalid_file_type'),
                    'errors' => ['file' => ['Only Excel and CSV files are allowed']],
                ];
            }

            $maxSize = 10 * 1024 * 1024;
            if ($file->getSize() > $maxSize) {
                return [
                    'success' => false,
                    'message' => __('user::app.import.file_too_large'),
                    'errors' => ['file' => ['File size must not exceed 10MB']],
                ];
            }

            $filePath = $this->uploadFile($file, 'user_imports', 'local');

            if (! $filePath) {
                return [
                    'success' => false,
                    'message' => __('user::app.import.failed_to_upload'),
                    'errors' => ['file' => ['Failed to store uploaded file']],
                ];
            }

            try {
                $import = new UsersImportPreview($chunkSize, $tenantId, $override);
                Excel::import($import, $filePath, 'local');

                return [
                    'success' => true,
                    'message' => __('user::app.import.preview_completed'),
                    'data' => ImportPreviewResponse::fromImportStats($import->getStats()),
                ];
            } finally {
                Storage::disk('local')->delete($filePath);
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('user::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Format bytes to human readable format
     */
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $unitIndex = 0;

        while ($bytes >= 1024 && $unitIndex < count($units) - 1) {
            $bytes /= 1024;
            $unitIndex++;
        }

        return round($bytes, 2).' '.$units[$unitIndex];
    }

    private function generateUniqueUsername(string $name): string
    {
        // Clean the name: remove special characters, convert to lowercase, replace spaces with underscores
        $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $name));
        $baseUsername = preg_replace('/\s+/', '_', trim($baseUsername));

        // Ensure minimum length of 6 characters
        if (strlen($baseUsername) < 6) {
            $baseUsername = $baseUsername.'_admin';
        }

        // Truncate to maximum 250 characters to leave room for suffix
        $baseUsername = substr($baseUsername, 0, 250);

        $username = $baseUsername;
        $counter = 1;

        // Keep generating until we find a unique username
        while ($this->userRepository->findByIdentity($username)) {
            $suffix = '_'.$counter;
            $maxLength = 256 - strlen($suffix);
            $username = substr($baseUsername, 0, $maxLength).$suffix;
            $counter++;
        }

        return $username;
    }

    /**
     * Assign an existing user as parent to a child user
     */
    public function assignParent(int $childId, int $parentId): array
    {
        try {
            // Verify child exists
            $child = $this->userRepository->find($childId);
            if (! $child) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.child_not_found'),
                    'status' => 404,
                ];
            }

            // Verify parent exists
            $parent = $this->userRepository->find($parentId);
            if (! $parent) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.parent_not_found'),
                    'status' => 404,
                ];
            }

            // Ensure they have the same tenant
            if ($child->tenant_id != $parent->tenant_id) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.different_tenants'),
                    'status' => 400,
                ];
            }

            // Check if relationship already exists
            if ($child->parents()->where('users.id', $parentId)->exists()) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.relationship_exists'),
                    'status' => 400,
                ];
            }

            // Prevent circular relationships (check if child is already a parent of the parent)
            if ($parent->parents()->where('users.id', $childId)->exists()) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.circular_relationship'),
                    'status' => 400,
                ];
            }

            // Create the relationship
            $child->parents()->attach($parentId);

            return [
                'success' => true,
                'message' => __('user::app.parent_child.assigned_successfully'),
                'status' => 200,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('app.something-went-wrong'),
                'errors' => [$e->getMessage()],
                'status' => 500,
            ];
        }
    }

    /**
     * Create a new parent user and assign to child
     */
    public function createAndAssignParent(array $parentData, int $childId): array
    {
        try {
            // Verify child exists
            $child = $this->userRepository->find($childId);
            if (! $child) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.child_not_found'),
                    'status' => 404,
                ];
            }

            // Ensure the new parent has the same tenant as the child
            if (isset($parentData['tenant_id']) && $parentData['tenant_id'] != $child->tenant_id) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.different_tenants'),
                    'status' => 400,
                ];
            }

            // Set the tenant_id to match the child's tenant
            $parentData['tenant_id'] = $child->tenant_id;
            $parentData['tenant_contract_id'] = $child->tenant_contract_id;

            // Create the parent user
            $parent = $this->create($parentData);

            if (! $parent) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.parent_creation_failed'),
                    'status' => 400,
                ];
            }

            // Assign the relationship
            $result = $this->assignParent($childId, $parent->id);

            if (! $result['success']) {
                // If assignment failed, delete the created parent
                $this->delete($parent->id);

                return $result;
            }

            return [
                'success' => true,
                'message' => __('user::app.parent_child.created_and_assigned_successfully'),
                'data' => [
                    'parent' => new \Modules\User\App\resources\Admin\User\UserResource($parent),
                    'child' => new \Modules\User\App\resources\Admin\User\UserResource($child),
                ],
                'status' => 201,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('app.something-went-wrong'),
                'errors' => [$e->getMessage()],
                'status' => 500,
            ];
        }
    }

    /**
     * Assign an existing user as child to a parent user
     */
    public function assignChild(int $parentId, int $childId): array
    {
        $result = $this->assignParent($childId, $parentId);

        if (($result['success'] ?? false) === true) {
            $result['message'] = __('user::app.parent_child.child_assigned_successfully');
        }

        return $result;
    }

    /**
     * Create a new child user and assign to parent
     */
    public function createAndAssignChild(array $childData, int $parentId): array
    {
        try {
            // Verify parent exists
            $parent = $this->userRepository->find($parentId);
            if (! $parent) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.parent_not_found'),
                    'status' => 404,
                ];
            }

            // Ensure the new child has the same tenant as the parent
            if (isset($childData['tenant_id']) && $childData['tenant_id'] != $parent->tenant_id) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.different_tenants'),
                    'status' => 400,
                ];
            }

            // Set the tenant_id to match the parent's tenant
            $childData['tenant_id'] = $parent->tenant_id;
            $childData['tenant_contract_id'] = $parent->tenant_contract_id;

            // Create the child user
            $child = $this->create($childData);

            if (! $child) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.child_creation_failed'),
                    'status' => 400,
                ];
            }

            // Assign the relationship
            $result = $this->assignParent($child->id, $parentId);

            if (! $result['success']) {
                // If assignment failed, delete the created child
                $this->delete($child->id);

                return $result;
            }

            return [
                'success' => true,
                'message' => __('user::app.parent_child.created_and_assigned_child_successfully'),
                'data' => [
                    'parent' => new \Modules\User\App\resources\Admin\User\UserResource($parent),
                    'child' => new \Modules\User\App\resources\Admin\User\UserResource($child),
                ],
                'status' => 201,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('app.something-went-wrong'),
                'errors' => [$e->getMessage()],
                'status' => 500,
            ];
        }
    }

    /**
     * Remove parent-child relationship
     */
    public function removeParent(int $childId, int $parentId): array
    {
        try {
            // Verify child exists
            $child = $this->userRepository->find($childId);
            if (! $child) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.child_not_found'),
                    'status' => 404,
                ];
            }

            // Verify parent exists
            $parent = $this->userRepository->find($parentId);
            if (! $parent) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.parent_not_found'),
                    'status' => 404,
                ];
            }

            // Check if relationship exists
            if (! $child->parents()->where('users.id', $parentId)->exists()) {
                return [
                    'success' => false,
                    'message' => __('user::app.parent_child.relationship_not_exists'),
                    'status' => 400,
                ];
            }

            // Remove the relationship
            $child->parents()->detach($parentId);

            return [
                'success' => true,
                'message' => __('user::app.parent_child.removed_successfully'),
                'status' => 200,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('app.something-went-wrong'),
                'errors' => [$e->getMessage()],
                'status' => 500,
            ];
        }
    }

    /**
     * Remove child-parent relationship
     */
    public function removeChild(int $parentId, int $childId): array
    {
        return $this->removeParent($childId, $parentId);
    }

    public function getUserParents(int $id, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->userRepository->getUserParents($id, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)->paginate($perPage);
    }

    public function getUserChildren(int $id, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->userRepository->getUserChildren($id, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)->paginate($perPage);
    }

    /**
     * Restore user account
     */
    public function restoreUserAccount(int $id)
    {
        return $this->userRepository->restoreUserAccount($id);
    }
}

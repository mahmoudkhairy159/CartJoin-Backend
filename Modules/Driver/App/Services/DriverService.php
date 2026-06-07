<?php

namespace Modules\Driver\App\Services;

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
use Modules\Driver\App\Contracts\DriverServiceInterface;
use Modules\Driver\App\Contracts\OtpServiceInterface;
use Modules\Driver\App\Enums\OtpPurpose;
use Modules\Driver\App\Http\Requests\Driver\Auth\ResetPasswordRequest;
use Modules\Driver\App\Imports\DriversImportPreview;
use Modules\Driver\App\Jobs\ImportDriversJob;
use Modules\Driver\App\Models\Driver;
use Modules\Driver\App\Models\DriverSession;
use Modules\Driver\App\Repositories\DriverRepository;
use Modules\Driver\App\resources\Driver\Driver\DriverResource;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

class DriverService implements DriverServiceInterface
{
    use UploadFileTrait;

    private const IMPORT_ALLOWED_EXTENSIONS = ['xlsx', 'xls', 'csv'];

    private const IMPORT_MAX_FILE_SIZE_BYTES = 10485760;

    public function __construct(
        protected DriverRepository $driverRepository,
        protected CoreConfigRepository $coreConfigRepository,
        private readonly string $guard = 'driver-api'
    ) {}

    /**
     * Get all drivers with filtering and pagination
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getAllDrivers(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->driverRepository->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)->paginate($perPage);
    }

    /**
     * Get all active drivers with filtering and pagination
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getAllActiveDrivers(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = 'created_at', string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->driverRepository->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)->paginate($perPage);
    }

    /**
     * Find group by ID
     *
     * @return Driver|null
     */
    public function findDriver($id, array $with = [], array $selected = [], array $withCount = [])
    {
        // Note: The ActiveScope will automatically filter by status=1 for user-api and driver-api guards
        // For admin-api, we can see all groups regardless of status
        return $this->driverRepository->getOneById($id, $with, $selected, $withCount);
    }

    /**
     * Update driver image
     *
     * @return Driver
     */
    public function updateDriverImage(int $id, array $data)
    {
        return $this->driverRepository->updateDriverImage($id, $data);
    }

    /**
     * Update driver language preference
     *
     * @return Driver
     */
    public function updateDriverLanguage(int $id, array $data)
    {
        return $this->driverRepository->updateDriverLanguage($id, $data);
    }

    /**
     * Update driver Theme preference
     *
     * @return Driver
     */
    public function updateDriverTheme(int $id, array $data)
    {
        return $this->driverRepository->updateDriverTheme($id, $data);
    }

    /**
     * Delete driver
     *
     * @return bool
     */
    public function deleteOne(int $id)
    {
        return $this->driverRepository->deleteOne($id);
    }

    /**
     * Delete driver account (self-delete: sets deleted_by_user_at).
     */
    public function deleteDriverAccount(int $id): bool
    {
        $driver = $this->driverRepository->find($id);
        if (! $driver) {
            return false;
        }
        $driver->update(['deleted_by_user_at' => now()]);

        return true;
    }

    /**
     * Restore driver account.
     */
    public function restoreDriverAccount(int $id)
    {
        return $this->driverRepository->restoreDriverAccount($id);
    }

    /**
     * Set FCM token for driver
     *
     * @return mixed
     */
    public function setFcmToken(array $data)
    {
        return $this->driverRepository->setFcmToken($data);
    }

    /**
     * Get driver notification settings
     *
     * @param  Driver  $driver
     * @return mixed
     */
    public function getDriverNotificationSettings($driver)
    {
        return $this->driverRepository->getDriverNotificationSettings($driver);
    }

    /**
     * Update driver notification settings
     *
     * @param  Driver  $driver
     * @return mixed
     */
    public function updateDriverNotificationSettings($driver, array $data)
    {
        return $this->driverRepository->updateDriverNotificationSettings($driver, $data);
    }

    /**
     * Update driver last login timestamp
     *
     * @param  Driver  $driver
     * @return void
     */
    public function updateDriverLastLoginAt($driver)
    {
        return $this->driverRepository->updateDriverLastLoginAt($driver);
    }

    /**
     * Toggle driver status
     *
     * @return Driver
     */
    public function toggleDriverStatus(int $id)
    {
        return $this->driverRepository->toggleDriverStatus($id);
    }

    /**
     * Get drivers by bucket ID
     *
     * @param  int  $bucketId
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getDriversByBucketId($bucketId)
    {
        return $this->driverRepository->getDriversByBucketId($bucketId);
    }

    /**
     * Verify driver account
     *
     * @param  int  $driverId
     * @return bool
     */
    public function verify($driverId)
    {
        return $this->driverRepository->verify($driverId);
    }

    /**
     * Update driver password
     *
     * @param  string  $password
     * @return bool
     */
    public function updatePassword(Driver $driver, $password)
    {
        return $this->driverRepository->updatePassword($driver, $password);
    }

    /**
     * Get first driver
     *
     * @return Driver|null
     */
    public function first()
    {
        return $this->driverRepository->first();
    }

    public function update(array $data, int $id): Driver|bool
    {
        if (! isset($data['password']) || ! $data['password']) {
            unset($data['password']);
        }

        $data = $this->normalizePhonePayload($data);

        return $this->driverRepository->updateOne($data, $id);
    }

    public function findByEmail(string $email)
    {
        return $this->driverRepository->where('email', $email)->first();
    }

    /**
     * Filter drivers
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function filter(array $filters)
    {
        return $this->driverRepository->filter($filters);
    }

    /**
     * Create driver
     *
     * @return Driver
     */
    public function create(array $data)
    {
        // Generate username if not provided
        if (empty($data['username'])) {
            $data['username'] = $this->generateUniqueUsername($data['name']);
        }

        $data = $this->normalizePhonePayload($data);

        return $this->driverRepository->createOne($data);
    }

    /**
     * Find driver by ID
     *
     * @return Driver|null
     */
    public function find(int $id)
    {
        return $this->driverRepository->find($id);
    }

    /**
     * Delete driver
     *
     * @return bool
     */
    public function delete(int $id)
    {
        return $this->driverRepository->delete($id);
    }

    /**
     * Handle driver login, authentication, and token generation
     */
    public function login(array $credentials): array
    {
        try {
            [$identity, $normalizedPhone, $phoneLoginEnabled, $dualLoginEnabled] = $this->resolveLoginContext($credentials);
            /** @var Driver|null $driver */
            $driver = $this->driverRepository->findByIdentity($normalizedPhone ?? $identity);
            // Check if driver exists
            if ($driver) {
                $this->validateDriverForLogin($driver);
                $this->validateDriverStatus($driver);
            }

            if (! $driver) {
                throw new Exception(__('driver::app.auth.login.invalid_identity_or_password'), 401);
            }

            if ($phoneLoginEnabled && ! $dualLoginEnabled && $normalizedPhone === null) {
                throw new Exception(__('driver::app.auth.login.invalid_identity_or_password'), 401);
            }

            $authCredentials = $this->buildAuthCredentials(
                (string) $credentials['password'],
                $driver,
                $phoneLoginEnabled,
                $normalizedPhone
            );

            if (! $jwtToken = Auth::guard($this->guard)->attempt($authCredentials)) {
                $this->handleFailedLogin($driver);
                throw new Exception(__('driver::app.auth.login.invalid_identity_or_password'), 401);
            }

            // Reset login attempts on successful login
            if ($driver) {
                $this->driverRepository->resetLoginAttempts($driver->id);
                $driver->last_login_at = now();
                $driver->save();
            }

            // Enforce max 2 active sessions per driver
            $this->createSession($driver, request());

            // Regenerate token with token_version claim
            $jwtToken = JWTAuth::fromUser($driver);

            $driver->load('vehicle.lastMaintenanceRoute', 'license');

            return $this->buildLoginSuccessResponse($driver, $jwtToken);
        } catch (\Exception $e) {
            return $this->buildFailedResponse($e->getMessage(), [], $this->normalizeExceptionStatusCode($e));
        }
    }

    /**
     * Reset admin login attempts
     */
    public function resetLoginAttempts(int $adminId): bool
    {
        return $this->driverRepository->resetLoginAttempts($adminId);
    }

    /**
     * Validate driver for login attempt
     *
     * @throws Exception
     */
    private function validateDriverForLogin(Driver $driver): void
    {
        // Check if driver is blocked
        if ($driver->blocked) {
            throw new Exception(__('driver::app.auth.login.account_blocked_generic'), 400);
        } elseif ($driver->deleted_by_user_at) {

            $message = __('driver::app.auth.deleted-account-message');
            Auth::guard($this->guard)->logout();

            throw new Exception($message, 400);
        }

        // Check login attempts and temporary block
        // if ($driver->last_failed_login_at) {
        //     $lastFailedLogin = Carbon::parse($driver->last_failed_login_at);

        //     if (
        //         $driver->login_attempts >= 20 &&
        //         ! $driver->blocked &&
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
     * Reset driver password using OTP code
     *
     * @return array
     */
    public function resetPassword(ResetPasswordRequest $request)
    {
        try {
            $otpCode = $request->code;
            [$driver, $isEmail, $normalizedPhone] = $this->resolveDriverByOtpIdentity((string) $request->identity);

            if (! $driver) {
                return [
                    'success' => false,
                    'data' => [],
                    'message' => __('driver::app.auth.reset-password.driver-not-found'),
                    'status' => 404,
                ];
            }
            $isValidOtp = app(OtpServiceInterface::class)->verifyOtp(
                $driver->id,
                $otpCode,
                OtpPurpose::PasswordReset->value,
                $isEmail ? null : $normalizedPhone
            );
            if (! $isValidOtp) {
                return [
                    'success' => false,
                    'data' => [],
                    'message' => __('driver::app.auth.verification.invalid_otp'),
                    'status' => 400,
                ];
            }
            $updated = $this->driverRepository->updatePassword($driver, $request->password);
            if ($updated) {
                app(OtpServiceInterface::class)->deleteAllByDriverId($driver->id);

                return [
                    'success' => true,
                    'data' => [],
                    'message' => __('driver::app.auth.reset-password.reset-successfully'),
                    'status' => 200,
                ];
            } else {
                return [
                    'success' => false,
                    'data' => [],
                    'message' => __('driver::app.auth.reset-password.reset-failed'),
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
     * Verify OTP code for driver
     *
     * @param  array  $data  (expects 'email' and 'code')
     * @return array
     */
    public function verifyOtp(array $data)
    {
        try {
            [$driver, $isEmail, $normalizedPhone] = $this->resolveDriverByOtpIdentity((string) ($data['identity'] ?? $data['phone'] ?? ''));

            if (! $driver) {
                return [
                    'success' => false,
                    'data' => [],
                    'message' => __('driver::app.auth.reset-password.driver-not-found'),
                    'status' => 404,
                ];
            }
            $isValidOtp = app(OtpServiceInterface::class)->checkOtp(
                $driver->id,
                (string) $data['code'],
                OtpPurpose::PasswordReset->value,
                $isEmail ? null : $normalizedPhone
            );
            if (! $isValidOtp) {
                return [
                    'success' => false,
                    'data' => [],
                    'message' => __('driver::app.auth.otp.invalid_otp'),
                    'status' => 400,
                ];
            }

            return [
                'success' => true,
                'data' => [],
                'message' => __('driver::app.auth.otp.valid_otp'),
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

    public function requestPhoneChange(Driver $driver, string $phone): bool
    {
        return false;
    }

    public function confirmPhoneChange(Driver $driver, string $otpCode): bool
    {
        return false;
    }

    /**
     * Social login or register with provider
     *
     * @return array
     */
    public function socialLoginOrRegister(string $provider, string $providerToken, array $deviceData = [])
    {
        try {
            // 1. Validate provider token and get driver info from provider
            $socialDriver = $this->validateProviderTokenAndGetDriver($provider, $providerToken);
            if (! $socialDriver) {
                return [
                    'success' => false,
                    'data' => [],
                    'message' => __('driver::app.auth.social.invalid_token'),
                    'status' => 401,
                ];
            }
            // 2. Find or create driver by email
            $driver = Driver::query()->where('email', $socialDriver['email'])->first();
            if (! $driver) {
                $driver = Driver::create([
                    'name' => $socialDriver['name'] ?? $socialDriver['nickname'] ?? $socialDriver['email'],
                    'email' => $socialDriver['email'],
                    'email_verified_at' => now(),
                    'password' => Str::random(16),
                    'avatar' => $socialDriver['avatar'] ?? null,
                ]);
            }

            $normalizedPhone = PhoneNormalizer::normalizePhone($deviceData['phone'] ?? null);
            if ($normalizedPhone && (! $driver->phone || $driver->phone === $normalizedPhone)) {
                $driver->phone = $normalizedPhone;
                $driver->normalized_phone = $normalizedPhone;
                $driver->phone_verified_at = now();
                $driver->save();
            }
            // 3. Link provider to driver (update or create)
            $driver->authProviders()->updateOrCreate(
                [
                    'provider' => $provider,
                    'provider_id' => $socialDriver['id'],
                ],
                [
                    'provider_email' => $socialDriver['email'],
                    'provider_token' => $providerToken,
                    'provider_avatar' => $socialDriver['avatar'] ?? null,
                ]
            );
            // 4. Enforce max 2 active sessions and generate JWT
            $this->createSession($driver, request());
            $jwtToken = JWTAuth::fromUser($driver);

            // 5. Optionally update device info, etc.
            // ...
            // 6. Return driver and token
            return [
                'success' => true,
                'data' => [
                    'driver' => new DriverResource($driver),
                    'token' => $jwtToken,
                    'expires_in_minutes' => Auth::factory()->getTTL(),
                    'requires_phone' => ! $driver->phone || ((bool) config('user_auth.driver.social_phone_enforcement_enabled', true) && ! $driver->phone_verified_at),
                ],
                'message' => __('driver::app.auth.login.logged_in_successfully'),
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
     * Validate provider token and get driver info from provider
     *
     * @return array|null
     */
    private function validateProviderTokenAndGetDriver(string $provider, string $providerToken)
    {
        try {
            $socialDriver = Socialite::driver($provider)->stateless()->userFromToken($providerToken);

            return [
                'id' => $socialDriver->getId(),
                'email' => $socialDriver->getEmail(),
                'name' => $socialDriver->getName(),
                'nickname' => $socialDriver->getNickname(),
                'avatar' => $socialDriver->getAvatar(),
            ];
        } catch (\Exception $e) {
            return null;
        }
    }

    private function normalizePhonePayload(array $data): array
    {
        if (! isset($data['phone'])) {
            return $data;
        }

        $normalizedPhone = PhoneNormalizer::normalizePhone($data['phone']);

        if ($normalizedPhone !== null) {
            $data['phone'] = $normalizedPhone;
            $data['normalized_phone'] = $normalizedPhone;
        }

        return $data;
    }

    /**
     * @return array{0: Driver|null, 1: bool, 2: string|null}
     */
    private function resolveDriverByOtpIdentity(string $identity): array
    {
        $identity = trim($identity);
        $isEmail = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
        $normalizedPhone = $isEmail ? null : PhoneNormalizer::normalizePhone($identity);

        $driver = $isEmail
            ? $this->driverRepository->where('email', $identity)->first()
            : ($normalizedPhone ? $this->driverRepository->findByPhone($normalizedPhone) : null);

        return [$driver, $isEmail, $normalizedPhone];
    }

    /**
     * Export drivers directly and return file download
     *
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|array
     */
    public function exportDrivers(array $filters = [], int $chunkSize = 1000)
    {
        try {
            // Get estimated count for the export
            $estimatedCount = $this->driverRepository->getDriversCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('driver::app.export.no_drivers_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            // Create the export with chunking
            $export = new \Modules\Driver\App\Exports\DriversExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'drivers_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            // Return direct download
            return \Maatwebsite\Excel\Facades\Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('driver::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Dispatch import drivers job
     */
    public function importDrivers(UploadedFile $file, int $chunkSize = 1000, bool $override = true): array
    {
        try {
            if ($validationError = $this->validateImportFile($file)) {
                return $validationError;
            }

            $filePath = $this->storeUploadedImportFileLocally($file, 'driver_imports/'.time().'_'.basename($file->getClientOriginalName()));

            if ($filePath === null) {
                return [
                    'success' => false,
                    'message' => __('driver::app.import.failed_to_upload'),
                    'errors' => ['file' => ['Failed to store uploaded file']],
                ];
            }

            // Generate a unique job ID
            $jobId = \Illuminate\Support\Str::uuid()->toString();

            // Dispatch the import job
            $job = ImportDriversJob::dispatch($filePath, $chunkSize, $jobId, $override);

            return [
                'success' => true,
                'message' => __('driver::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('driver::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Validate drivers import file without persisting (dry-run).
     */
    public function validateDriversImport(UploadedFile $file, int $chunkSize = 1000, bool $override = true): array
    {
        try {
            if ($validationError = $this->validateImportFile($file)) {
                return $validationError;
            }

            $filePath = $this->storeUploadedImportFileLocally($file, 'driver_imports/preview_'.time().'_'.basename($file->getClientOriginalName()));

            if ($filePath === null) {
                return [
                    'success' => false,
                    'message' => __('driver::app.import.failed_to_upload'),
                    'errors' => ['file' => ['Failed to store uploaded file']],
                ];
            }

            try {
                $import = new DriversImportPreview($chunkSize, $override);
                Excel::import($import, $filePath, 'local');

                return [
                    'success' => true,
                    'message' => __('driver::app.import.preview_completed'),
                    'data' => ImportPreviewResponse::fromImportStats($import->getStats()),
                ];
            } finally {
                if ($filePath !== '') {
                    Storage::disk('local')->delete($filePath);
                }
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('driver::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    private function validateImportFile(UploadedFile $file): ?array
    {
        $fileExtension = $file->getClientOriginalExtension();

        if (! in_array(strtolower($fileExtension), self::IMPORT_ALLOWED_EXTENSIONS)) {
            return [
                'success' => false,
                'message' => __('driver::app.import.invalid_file_type'),
                'errors' => ['file' => ['Only Excel and CSV files are allowed']],
            ];
        }

        if ($file->getSize() > self::IMPORT_MAX_FILE_SIZE_BYTES) {
            return [
                'success' => false,
                'message' => __('driver::app.import.file_too_large'),
                'errors' => ['file' => ['File size must not exceed 10MB']],
            ];
        }

        return null;
    }

    /**
     * Persist an import upload to the local disk without using {@see UploadedFile::storeAs()},
     * which relies on {@see \SplFileInfo::getRealPath()} and can fail on Windows (empty path → fopen ValueError).
     *
     * @return non-empty-string|null Relative path on disk, or null on failure
     */
    private function storeUploadedImportFileLocally(UploadedFile $file, string $relativePath): ?string
    {
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '') {
            return null;
        }

        try {
            $contents = $file->getContent();
        } catch (FileException) {
            return null;
        }

        if (! Storage::disk('local')->put($relativePath, $contents)) {
            return null;
        }

        return $relativePath;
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

    /**
     * Generate a unique username based on the driver's name
     */
    private function generateUniqueUsername(string $name): string
    {
        // Clean the name: remove special characters, convert to lowercase, replace spaces with underscores
        $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $name));
        $baseUsername = preg_replace('/\s+/', '_', trim($baseUsername));

        // Ensure minimum length of 6 characters
        if (strlen($baseUsername) < 6) {
            $baseUsername = $baseUsername.'_driver';
        }

        // Truncate to maximum 250 characters to leave room for suffix
        $baseUsername = substr($baseUsername, 0, 250);

        $username = $baseUsername;
        $counter = 1;

        // Keep generating until we find a unique username
        while ($this->driverRepository->findByIdentity($username)) {
            $suffix = '_'.$counter;
            $maxLength = 256 - strlen($suffix);
            $username = substr($baseUsername, 0, $maxLength).$suffix;
            $counter++;
        }

        return $username;
    }

    private function createSession(Driver $driver, $request): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($driver, $request) {
            $driver->increment('token_version', 1, []);
            $driver->refresh();

            // Enforce max 2 active sessions: invalidate oldest sessions to make room for the new one
            $activeSessions = DriverSession::where('driver_id', $driver->id)
                ->latest()  // newest first (created_at DESC)
                ->lockForUpdate()
                ->get();

            $maxSessions = 1;
            if ($activeSessions->count() >= $maxSessions) {
                // Keep (maxSessions - 1) newest, delete all older ones (oldest sessions invalidated first)
                $toDelete = $activeSessions->skip($maxSessions - 1);
                DriverSession::whereIn('id', $toDelete->pluck('id'))->delete();
            }

            DriverSession::create([
                'driver_id' => $driver->id,
                'token_version' => $driver->token_version,
                'device_id' => $request->header('X-Device-Id'),
                'ip_address' => $request->ip(),
                'last_used_at' => now(),
            ]);
        });
    }

    /**
     * Handle failed login attempt
     */
    private function handleFailedLogin(?Driver $driver): void
    {
        if ($driver) {
            $driver->increment('login_attempts', 1, []);
            $driver->last_failed_login_at = now();

            // Block the driver if they exceed 5 attempts
            // if ($driver->login_attempts >= 5) {
            //     $driver->blocked = 1;
            // }

            $driver->save();
        }
    }

    /**
     * Validate driver status after authentication
     *
     * @throws Exception
     */
    private function validateDriverStatus(Driver $driver): void
    {
        if ($driver->blocked) {
            Auth::guard($this->guard)->logout();
            throw new Exception(__('driver::app.auth.login.account_blocked_generic'), 400);
        }

        if (! $driver->status && $driver->phone_verified_at) {
            $message = 'Your Account Is Inactive';
            Auth::guard($this->guard)->logout();
            throw new Exception($message, 400);
        }
    }

    private function resolveLoginContext(array $credentials): array
    {
        $identity = (string) ($credentials['identity'] ?? '');
        $normalizedPhone = PhoneNormalizer::normalizePhone($identity);

        return [
            $identity,
            $normalizedPhone,
            (bool) config('user_auth.driver.phone_login_enabled', true),
            (bool) config('user_auth.driver.dual_login_enabled', true),
        ];
    }

    private function buildAuthCredentials(string $password, $driver, bool $phoneLoginEnabled, ?string $normalizedPhone): array
    {
        $authCredentials = ['password' => $password];
        if ($phoneLoginEnabled && $normalizedPhone !== null) {
            $authCredentials['phone'] = $normalizedPhone;

            return $authCredentials;
        }

        $authCredentials['email'] = $driver->email;

        return $authCredentials;
    }

    private function buildLoginSuccessResponse($driver, string $jwtToken): array
    {
        // phone_verified_at may be null for legacy/seeded accounts; allow login without OTP flow.
        return [
            'success' => true,
            'data' => [
                'driver' => new DriverResource($driver),
                'token' => $jwtToken,
                'expires_in_minutes' => Auth::guard($this->guard)->factory()->getTTL(),
                'verification_needed' => false,
            ],
            'message' => __('driver::app.auth.login.logged_in_successfully'),
            'status' => 200,
        ];
    }

    private function buildFailedResponse(string $message, array $data = [], int $status = 500): array
    {
        return [
            'success' => false,
            'data' => $data,
            'message' => $message,
            'status' => $status,
        ];
    }

    private function normalizeExceptionStatusCode(Exception $exception): int
    {
        $status = $exception->getCode();

        if (! is_int($status) && ! is_numeric($status)) {
            return 500;
        }

        $status = (int) $status;

        return $status >= 400 && $status <= 599 ? $status : 500;
    }
}

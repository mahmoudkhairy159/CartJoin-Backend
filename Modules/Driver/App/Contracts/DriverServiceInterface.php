<?php

namespace Modules\Driver\App\Contracts;

use Illuminate\Http\UploadedFile;
use Modules\Driver\App\Http\Requests\Driver\Auth\ResetPasswordRequest;
use Modules\Driver\App\Models\Driver;

interface DriverServiceInterface
{
    /**
     * Get all drivers with filtering and pagination
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getAllDrivers(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []);

    /**
     * Get all active drivers with filtering and pagination
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getAllActiveDrivers(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'asc', $perPage = 15, array $withCount = []);

    /**
     * Find driver by ID
     *
     * @return Driver|null
     */
    public function findDriver($id, array $with = [], array $selected = [], array $withCount = []);

    /**
     * Update driver image
     *
     * @return Driver
     */
    public function updateDriverImage(int $id, array $data);

    /**
     * Update driver language preference
     *
     * @return Driver
     */
    public function updateDriverLanguage(int $id, array $data);

    /**
     * Update driver Theme preference
     *
     * @return Driver
     */
    public function updateDriverTheme(int $id, array $data);

    /**
     * Delete driver
     *
     * @return bool
     */
    public function deleteOne(int $id);

    /**
     * Delete driver account (self-delete: sets deleted_by_user_at).
     */
    public function deleteDriverAccount(int $id): bool;

    /**
     * Restore driver account (clear deleted_by_user_at).
     */
    public function restoreDriverAccount(int $id);

    /**
     * Set FCM token for driver
     *
     * @return mixed
     */
    public function setFcmToken(array $data);

    /**
     * Get driver notification settings
     *
     * @param  Driver  $driver
     * @return mixed
     */
    public function getDriverNotificationSettings($driver);

    /**
     * Update driver notification settings
     *
     * @param  Driver  $driver
     * @return mixed
     */
    public function updateDriverNotificationSettings($driver, array $data);

    /**
     * Update driver last login timestamp
     *
     * @param  Driver  $driver
     * @return void
     */
    public function updateDriverLastLoginAt($driver);

    /**
     * Toggle driver status
     *
     * @return Driver
     */
    public function toggleDriverStatus(int $id);

    /**
     * Get drivers by bucket ID
     *
     * @param  int  $bucketId
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getDriversByBucketId($bucketId);

    /**
     * Verify driver account
     *
     * @param  int  $driverId
     * @return bool
     */
    public function verify($driverId);

    /**
     * Update driver password
     *
     * @param  string  $password
     * @return bool
     */
    public function updatePassword(Driver $driver, $password);

    /**
     * Get first driver
     *
     * @return Driver|null
     */
    public function first();

    /**
     * Update driver
     *
     * @return Driver
     */
    public function update(array $data, int $id);

    /**
     * Find driver by email
     *
     * @return Driver|null
     */
    public function findByEmail(string $email);

    /**
     * Filter drivers
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function filter(array $filters);

    /**
     * Create driver
     *
     * @return Driver
     */
    public function create(array $data);

    /**
     * Find driver by ID
     *
     * @return Driver|null
     */
    public function find(int $id);

    /**
     * Delete driver
     *
     * @return bool
     */
    public function delete(int $id);

    /**
     * Attempt admin login
     *
     * @throws \Exception
     */
    public function login(array $credentials): array;

    /**
     * Reset driver password using OTP code
     *
     * @return array
     */
    public function resetPassword(ResetPasswordRequest $request);

    /**
     * Verify OTP code for driver
     *
     * @param  array  $data  (expects 'email' and 'code')
     * @return array
     */
    public function verifyOtp(array $data);

    /**
     * Social login or register with provider
     *
     * @return array
     */
    public function socialLoginOrRegister(string $provider, string $providerToken, array $deviceData = []);

    /**
     * Export drivers directly and return file download
     *
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse|array
     */
    public function exportDrivers(array $filters = [], int $chunkSize = 1000);

    /**
     * Dispatch import drivers job
     */
    public function importDrivers(UploadedFile $file, int $chunkSize = 1000, bool $override = true): array;

    /**
     * Validate driver import file without persisting (dry-run).
     *
     * @return array{success: bool, message: string, data?: array<string, mixed>, errors?: array<int|string, mixed>}
     */
    public function validateDriversImport(UploadedFile $file, int $chunkSize = 1000, bool $override = true): array;

    public function requestPhoneChange(Driver $driver, string $phone): bool;

    public function confirmPhoneChange(Driver $driver, string $otpCode): bool;
    
}

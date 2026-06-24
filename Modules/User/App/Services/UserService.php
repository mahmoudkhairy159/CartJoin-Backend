<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use App\Support\ImportPreviewResponse;
use App\Support\PhoneNormalizer;
use App\Traits\UploadFileTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Repositories\CoreConfigRepository;
use Modules\User\App\Contracts\OtpServiceInterface;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Enums\OtpPurpose;
use Modules\User\App\Exports\UsersExport;
use Modules\User\App\Imports\UsersImportPreview;
use Modules\User\App\Jobs\ImportUsersJob;
use Modules\User\App\Models\User;
use Modules\User\App\Notifications\SendUserOtpNotification;
use Modules\User\App\Repositories\UserRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UserService extends BaseService implements UserServiceInterface
{
    use UploadFileTrait;

    public function __construct(
        protected UserRepository $userRepository,
        protected CoreConfigRepository $coreConfigRepository
    ) {}

    /**
     * Get all users with filtering and pagination.
     *
     * @return LengthAwarePaginator
     */
    public function getAllUsers(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->userRepository->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)->paginate($perPage);
    }

    /**
     * Get all tenant users with filtering and pagination.
     *
     * @return LengthAwarePaginator
     */
    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = [])
    {
        return $this->userRepository->getAllTenantUsers($tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)->paginate($perPage);
    }

    /**
     * Get all active users with filtering and pagination.
     *
     * @return LengthAwarePaginator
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
        // The ActiveScope filters by status=1 for user-api requests.
        // For admin-api, admins can see users regardless of status.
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
     */
    public function deleteOne(int $id): bool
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
    public function toggleIsActive(int $id)
    {
        return $this->userRepository->toggleIsActive($id);
    }

    /**
     * Get users by bucket ID
     *
     * @param  int  $bucketId
     * @return Collection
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
     * @return Builder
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
     * Export users directly and return file download
     *
     * @return BinaryFileResponse|array
     */
    public function export(array $filters = [], int $chunkSize = 1000)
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
            $export = new UsersExport($filters, $chunkSize);

            // Generate filename
            $fileName = 'users_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            // Return direct download
            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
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
    public function import(UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array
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
            $jobId = Str::uuid()->toString();

            // Dispatch the import job
            $job = ImportUsersJob::dispatch($filePath, $chunkSize, $jobId, $tenantId, $override);

            return [
                'success' => true,
                'message' => __('user::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('user::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    public function validateImport(UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array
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
        } catch (Exception $e) {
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
     * Restore user account
     */
    public function restoreUserAccount(int $id)
    {
        return $this->userRepository->restoreUserAccount($id);
    }

    // BaseServiceInterface delegates

    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator
    {
        return $this->getAllUsers($filters, $with, $selected, $sortBy, $sortDirection, $perPage, $withCount);
    }

    public function createOne(array $data): Model
    {
        $record = $this->create($data);

        if (! $record) {
            throw new Exception(__('basemodule::app.create-failed'));
        }

        return $record;
    }

    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): Model
    {
        return $this->findUser($id, $with, $selected, $withCount);
    }

    public function updateOne(array $data, int $id): bool
    {
        return (bool) $this->update($data, $id);
    }
}

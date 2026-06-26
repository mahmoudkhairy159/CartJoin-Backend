<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use App\Support\ImportPreviewResponse;
use App\Support\PhoneNormalizer;
use App\Traits\UploadFileTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Exports\UsersExport;
use Modules\User\App\Imports\UsersImportPreview;
use Modules\User\App\Jobs\ImportUsersJob;
use Modules\User\App\Models\User;
use Modules\User\App\Repositories\UserRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UserService extends BaseService implements UserServiceInterface
{
    use UploadFileTrait;

    private const ALLOWED_IMPORT_EXTENSIONS = ['xlsx', 'xls', 'csv'];

    private const MAX_IMPORT_FILE_SIZE_BYTES = 10 * 1024 * 1024;

    public function __construct(
        protected UserRepository $userRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->userRepository;
    }

    // ── Entity-specific list variants ──

    /**
     * Get all tenant users with filtering and pagination.
     */
    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator
    {
        return $this->userRepository
            ->getAllTenantUsers($tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate($perPage);
    }

    // ── CRUD (BaseServiceInterface) with User-specific business rules ──

    /**
     * Create a user: generate a username when missing and normalize the phone.
     */
    public function createOne(array $data): Model
    {
        if (empty($data['username'])) {
            $data['username'] = $this->generateUniqueUsername($data['name']);
        }

        $this->normalizePhoneData($data);

        // Delegate the create + failure handling to BaseService instead of
        // duplicating its "create via repo and throw on failure" block here.
        return parent::createOne($data);
    }

    /**
     * Update a user: strip empty passwords and normalize the phone.
     */
    public function updateOne(array $data, int $id): bool
    {
        if (! isset($data['password']) || ! $data['password']) {
            unset($data['password']);
        }

        $this->normalizePhoneData($data);

        return (bool) $this->userRepository->updateOne($data, $id);
    }

    /**
     * Find a user by ID.
     * Throws ModelNotFoundException when missing so controllers can map it to a
     * 404 (matching the existing `instanceof ModelNotFoundException` checks).
     */
    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): Model
    {
        $user = $this->userRepository->getOneById($id, $with, $selected, $withCount);

        if (! $user) {
            throw new ModelNotFoundException(
                __('basemodule::app.not-found').' [id: '.$id.']'
            );
        }

        return $user;
    }

    /**
     * Delete a user.
     * Returns bool (instead of throwing like the base implementation) to match
     * the controllers' failure-handling expectations.
     */
    public function deleteOne(int $id): bool
    {
        return $this->userRepository->deleteOne($id);
    }

    // ── Profile / image / language ──

    public function updateUserImage(int $id, array $data)
    {
        return $this->userRepository->updateUserImage($id, $data);
    }

    public function updateUserLanguage(int $id, array $data)
    {
        return $this->userRepository->updateUserLanguage($id, $data);
    }

    // ── Account lifecycle ──

    public function toggleIsActive(int $id)
    {
        return $this->userRepository->toggleIsActive($id);
    }

    public function verify($userId)
    {
        return $this->userRepository->verify($userId);
    }

    /**
     * Self-delete: marks the account for later removal (deleted_by_user_at).
     */
    public function deleteUserAccount(int $id): bool
    {
        $user = $this->userRepository->getOneById($id);
        if (! $user) {
            return false;
        }

        return (bool) $user->update(['deleted_by_user_at' => now()]);
    }

    public function restoreUserAccount(int $id)
    {
        return $this->userRepository->restoreUserAccount($id);
    }

    // ── Notifications / FCM ──

    public function setFcmToken(array $data)
    {
        return $this->userRepository->setFcmToken($data);
    }

    public function updateUserLastLoginAt($user)
    {
        return $this->userRepository->updateUserLastLoginAt($user);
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

    // ── Export / Import (BaseServiceInterface overrides) ──

    /**
     * Export users directly and return file download
     *
     * @return BinaryFileResponse|array
     */
    public function export(array $filters = [], int $chunkSize = 1000)
    {
        try {
            $estimatedCount = $this->userRepository->countForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('user::app.export.no_users_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new UsersExport($filters, $chunkSize);
            $fileName = 'users_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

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
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];
            $jobId = Str::uuid()->toString();
            ImportUsersJob::dispatch($filePath, $chunkSize, $jobId, $tenantId, $override);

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
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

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

    // ── Private helpers ──

    /**
     * Normalize the `phone` field in-place and mirror it to `normalized_phone`.
     * Shared by createOne() and updateOne() to keep the rule in one place.
     */
    private function normalizePhoneData(array &$data): void
    {
        if (! isset($data['phone'])) {
            return;
        }

        $normalizedPhone = PhoneNormalizer::normalizePhone($data['phone']);
        $data['phone'] = $normalizedPhone;
        $data['normalized_phone'] = $normalizedPhone;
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
     * Validate the import file type/size and move it to local storage.
     * Shared by import() and validateImport() to avoid duplicating the checks.
     */
    private function validateAndUploadImportFile(UploadedFile $file): array
    {
        $fileExtension = strtolower($file->getClientOriginalExtension());
        if (! in_array($fileExtension, self::ALLOWED_IMPORT_EXTENSIONS, true)) {
            return [
                'success' => false,
                'message' => __('user::app.import.invalid_file_type'),
                'errors' => ['file' => [__('user::app.import.invalid_file_type')]],
            ];
        }

        if ($file->getSize() > self::MAX_IMPORT_FILE_SIZE_BYTES) {
            return [
                'success' => false,
                'message' => __('user::app.import.file_too_large'),
                'errors' => ['file' => [__('user::app.import.file_too_large')]],
            ];
        }

        $filePath = $this->uploadFile($file, 'user_imports', 'local');
        if (! $filePath) {
            return [
                'success' => false,
                'message' => __('user::app.import.failed_to_upload'),
                'errors' => ['file' => [__('user::app.import.failed_to_upload')]],
            ];
        }

        return [
            'success' => true,
            'file_path' => $filePath,
        ];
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
}

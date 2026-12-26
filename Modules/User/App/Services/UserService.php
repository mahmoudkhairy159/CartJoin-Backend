<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use App\Support\ApiPagination;
use App\Support\PhoneNormalizer;
use App\Traits\HandlesExcelImport;
use App\Traits\UploadFileTrait;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Auth\App\Contracts\User\GlobalCustomerRecoveryServiceInterface;
use Modules\BaseModule\App\Services\BaseService;
use Modules\User\App\Contracts\CustomerDataExportRepositoryInterface;
use Modules\User\App\Contracts\CustomerDuplicateCaseRepositoryInterface;
use Modules\User\App\Contracts\TenantCustomerRepositoryInterface;
use Modules\User\App\Contracts\UserRepositoryInterface;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Enums\UserExportJobStatus;
use Modules\User\App\Enums\UserExportJobType;
use Modules\User\App\Events\UserRegistered;
use Modules\User\App\Jobs\GenerateUsersExportJob;
use Modules\User\App\Jobs\GenerateUsersImportPreviewJob;
use Modules\User\App\Jobs\ImportTenantUsersJob;
use Modules\User\App\Jobs\ImportUsersJob;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
use Modules\User\App\Models\UserExportJob;
use Modules\Webhook\App\Contracts\WebhookPublicationInterface;

class UserService extends BaseService implements UserServiceInterface
{
    use HandlesExcelImport;
    use UploadFileTrait;

    public function __construct(
        private readonly TenantCustomerRepositoryInterface $customers,

        private readonly CustomerDataExportRepositoryInterface $exports,

        protected UserRepositoryInterface $userRepository,
        private readonly CustomerDuplicateCaseRepositoryInterface $duplicateCases,
        private readonly GlobalCustomerRecoveryServiceInterface $recovery,
    ) {}

    protected function getRepository(): UserRepositoryInterface
    {
        return $this->userRepository;
    }

    public function createOne(array $data): Model
    {
        $data['phone'] = PhoneNormalizer::normalizePhone($data['phone'] ?? null);
        if ($data['phone'] === null) {
            throw ValidationException::withMessages(['phone' => __('auth::customer.invalid_phone')]);
        }
        $data['password'] = Str::random(48);
        $data['must_change_password'] = 1;
        unset($data['verified_at'], $data['phone_verified_at']);

        $localState = null;
        if (app(TenantContextInterface::class)->surface() === Surface::TENANT_ADMIN) {
            $localState = ['is_active' => (int) ($data['is_active'] ?? 1), 'blocked' => (int) ($data['blocked'] ?? 0)];
            $data['is_active'] = 1;
            $data['blocked'] = 0;
        }

        return DB::transaction(function () use ($data, $localState): Model {
            $user = parent::createOne($data);
            if ($localState !== null) {
                $this->localRelationship((int) $user->id)->update($localState);
            }
            app(WebhookPublicationInterface::class)->publishAfterCommit(new UserRegistered($user->fresh()));

            return $user;
        });
    }

    // ── Entity-specific list variants ──

    public function requireTenantCustomer(?int $tenantId, int $userId): void
    {
        if ($tenantId === null || ! $this->userRepository->belongsToTenant($tenantId, $userId)) {
            throw new ModelNotFoundException(__('basemodule::app.not-found'));
        }
    }

    /**
     * Get all tenant users with filtering and pagination.
     */
    public function getAllTenantUsers(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator
    {
        return $this->userRepository
            ->getAllTenantUsers($tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    // ── CRUD (BaseServiceInterface) with User-specific business rules ──

    /**
     * BUG-004 — the repository swallows persistence exceptions and returns
     * `false`; every one of the three User update surfaces (self-service,
     * Admin, Tenant-via-BaseController) previously ignored that return value
     * and reported success anyway. Throwing here forces all three callers'
     * existing try/catch blocks to surface a non-success response instead.
     */
    public function updateOne(array $data, int $id): bool
    {
        if (app(TenantContextInterface::class)->surface() === Surface::TENANT_ADMIN) {
            $relationship = $this->localRelationship($id);

            return $relationship->update(array_intersect_key($data, array_flip(['is_active', 'blocked'])));
        }
        unset($data['password'], $data['email'], $data['phone'], $data['normalized_phone'], $data['username']);
        $updated = $this->userRepository->updateOne($data, $id);

        if (! $updated) {
            throw new Exception(__('user::app.users.update-persistence-failed'));
        }

        return true;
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
        if (app(TenantContextInterface::class)->surface() === Surface::TENANT_ADMIN) {
            return $this->localRelationship($id)->update(['is_active' => 0, 'blocked' => 1]);
        }
        $customer = $this->findOneById($id);

        return (bool) $customer->update(['deleted_by_user_at' => now()]);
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

    public function updateUserPreferences(int $id, array $data)
    {
        return $this->userRepository->updateUserPreferences($id, $data);
    }

    // ── Account lifecycle ──

    public function toggleIsActive(int $id)
    {
        if (app(TenantContextInterface::class)->surface() === Surface::TENANT_ADMIN) {
            $relationship = $this->localRelationship($id);
            $relationship->update(['is_active' => $relationship->is_active === 1 ? 0 : 1]);

            return $relationship;
        }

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
        return DB::transaction(function () use ($id): User {
            $user = $this->userRepository->lockClosedCustomer($id);
            $user->forceFill(['deleted_by_user_at' => null, 'token_version' => (int) $user->token_version + 1])->saveOrFail();
            $user->fcmTokens()->delete();
            app(AuditLogServiceInterface::class)->recordTransactional(null, 'customer.account_restored', $user, [], Auth::guard('admin-api')->user());

            return $user;
        }, 3);
    }

    public function closedAccount(int $id): array
    {
        $user = $this->userRepository->closedCustomer($id);
        app(AuditLogServiceInterface::class)->recordTransactional(null, 'customer.account_closure_viewed', $user, [], Auth::guard('admin-api')->user());

        $account = $this->duplicateCases->inventory($id);

        return [
            'id' => $user->id,
            'closed_at' => $user->deleted_by_user_at?->toIso8601String(),
            'erased_at' => $user->account_erased_at?->toIso8601String(),
            'retention_review' => [
                ...$this->duplicateCases->unresolvedObligations($id),
                'wallet_balances' => $account['wallet_balances'],
                'wallet_holds' => $account['wallet_holds'],
                'loyalty_balances' => $account['loyalty_balances'],
            ],
        ];
    }

    public function inviteUser(int $id, string $ip, string $locale): void
    {
        $user = $this->findOneById($id);
        $context = app(TenantContextInterface::class);
        if ($context->surface() === Surface::TENANT_ADMIN) {
            $relationship = $this->localRelationship($id);
            abort_unless((int) $user->tenant_id === $context->id(), 404);
            abort_unless($relationship->is_active === 1 && $relationship->blocked === 0, 409, __('auth::customer.setup_unavailable'));
        }

        $phone = PhoneNormalizer::normalizePhone($user->phone);
        abort_unless($user->must_change_password && ! $user->is_guest && $user->is_active && ! $user->blocked && $phone !== null,
            409, __('auth::customer.setup_unavailable'));
        $this->recovery->requestSetupInvitation($id, $phone, $ip, $user->preferable_language ?? $locale);
    }

    // ── Notifications / FCM ──

    // NOTE: FCM-token registration is owned by the Auth module
    // (Modules/Auth/.../User/AuthController::setFcmToken, route
    // POST /api/user/v1/update-fcm-token). The User module's dead
    // setFcmToken() path was removed in the 029-user-audit — do not
    // re-introduce a competing User-side FCM registration route.

    public function updateUserLastLoginAt($user)
    {
        return $this->userRepository->updateUserLastLoginAt($user);
    }

    // NOTE: Phone change (request + OTP confirmation) is owned by the Auth
    // module (Modules\Auth\App\Services\User\OtpService). Do not re-implement
    // it here — it would duplicate the OTP issuance/verification flow and
    // bypass the centralized OtpPurpose handling.

    // ── Export / Import (BaseServiceInterface overrides) ──

    /**
     * Queue the users XLSX export on the `exports` queue (PERF-001) and
     * return a job identifier for status/download polling instead of
     * generating the workbook inline.
     */
    public function export(array $filters = [], int $chunkSize = 1000, string $requesterGuard = 'admin-api', ?int $requesterId = null): array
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

            $tenantId = isset($filters['customerTenantId']) ? (int) $filters['customerTenantId'] : (isset($filters['tenantId']) ? (int) $filters['tenantId'] : null);

            $job = new UserExportJob([
                'public_id' => Str::uuid()->toString(),
                'tenant_id' => $tenantId,
                'type' => UserExportJobType::EXPORT->value,
                'status' => UserExportJobStatus::QUEUED->value,
                'requester_guard' => $requesterGuard,
                'requester_id' => $requesterId,
                'filters_snapshot' => $filters,
                'requested_at' => now(),
            ]);
            $this->exports->persistRequest($job);

            GenerateUsersExportJob::dispatch($job->public_id);

            return [
                'success' => true,
                'message' => __('user::app.export.job_dispatched'),
                'data' => [
                    'job_id' => $job->public_id,
                    'status' => $job->status->name,
                    'estimated_count' => $estimatedCount,
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('user::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Retrieve the status (and, once completed, a download reference) of a
     * previously queued export/import-preview job. Scoped to the requesting
     * actor so no other admin/tenant-admin/vendor-admin can read a job that
     * is not theirs.
     */
    public function showExportJob(string $publicId, string $requesterGuard, ?int $requesterId, UserExportJobType $expectedType = UserExportJobType::EXPORT): array
    {
        $job = $this->findOwnedExportJob($publicId, $requesterGuard, $requesterId);
        if ($job === null || $job->type !== $expectedType) {
            return [
                'success' => false,
                'message' => __('basemodule::app.not-found'),
                'errors' => [],
            ];
        }

        if ($job->status === UserExportJobStatus::COMPLETED && $job->isExpired()) {
            return [
                'success' => false,
                'message' => __('user::app.export.job_expired'),
                'errors' => [],
            ];
        }

        $data = [
            'job_id' => $job->public_id,
            'status' => $job->status->name,
            'requested_at' => $job->requested_at,
            'completed_at' => $job->completed_at,
        ];

        if ($job->status === UserExportJobStatus::COMPLETED) {
            $data['expires_at'] = $job->expires_at;
            $data[$job->type === UserExportJobType::EXPORT ? 'row_count' : 'preview'] =
                $job->type === UserExportJobType::EXPORT ? $job->row_count : $job->stats_snapshot;
        }

        if ($job->status === UserExportJobStatus::FAILED) {
            $data['error'] = __('basemodule::app.something-went-wrong');
        }

        return [
            'success' => true,
            'message' => __('user::app.export.job_status_retrieved'),
            'data' => $data,
        ];
    }

    /**
     * Download a completed export job's workbook. Returns an error payload
     * (never a 404 leak) when the job is missing, unowned, unfinished, or expired.
     *
     * @return array{success: bool, message: string, errors?: array, disk?: string, path?: string, file_name?: string}
     */
    public function downloadExportJob(string $publicId, string $requesterGuard, ?int $requesterId): array
    {
        $job = $this->findOwnedExportJob($publicId, $requesterGuard, $requesterId);
        if ($job === null || $job->type !== UserExportJobType::EXPORT) {
            return [
                'success' => false,
                'message' => __('basemodule::app.not-found'),
                'errors' => [],
            ];
        }

        if ($job->status !== UserExportJobStatus::COMPLETED) {
            return [
                'success' => false,
                'message' => __('user::app.export.job_not_ready'),
                'errors' => [],
            ];
        }

        if ($job->isExpired() || ! Storage::disk($job->storage_disk)->exists($job->file_path)) {
            return [
                'success' => false,
                'message' => __('user::app.export.job_expired'),
                'errors' => [],
            ];
        }

        return [
            'success' => true,
            'message' => __('user::app.export.job_status_retrieved'),
            'disk' => $job->storage_disk,
            'path' => $job->file_path,
            'file_name' => 'users_export_'.$job->public_id.'.xlsx',
        ];
    }

    private function findOwnedExportJob(string $publicId, string $requesterGuard, ?int $requesterId): ?UserExportJob
    {
        return $this->exports->staffJob($publicId, $requesterGuard, $requesterId, app(TenantContextInterface::class)->id());
    }

    /**
     * Dispatch import users job
     */
    public function import(UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true): array
    {
        if ($tenantId !== null && app(TenantContextInterface::class)->surface() === Surface::TENANT_ADMIN) {
            return ['success' => false, 'message' => __('user::app.users.central-import-restricted'), 'errors' => []];
        }
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];
            $jobId = Str::uuid()->toString();
            if ($tenantId === null) {
                ImportUsersJob::dispatch($filePath, $chunkSize, $jobId, $override)->onQueue('imports');
            } else {
                ImportTenantUsersJob::dispatch($filePath, $chunkSize, $jobId, $tenantId, $override, false, Auth::guard('admin-api')->check())->onQueue('imports');
            }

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

    /**
     * Queue the import dry-run preview on the `imports` queue (PERF-001)
     * instead of parsing the whole workbook inline, and return a job
     * identifier for status polling.
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 1000, ?int $tenantId = null, bool $override = true, string $requesterGuard = 'admin-api', ?int $requesterId = null): array
    {
        if ($tenantId !== null && app(TenantContextInterface::class)->surface() === Surface::TENANT_ADMIN) {
            return ['success' => false, 'message' => __('user::app.users.central-import-restricted'), 'errors' => []];
        }
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

            $job = new UserExportJob([
                'public_id' => Str::uuid()->toString(),
                'tenant_id' => $tenantId,
                'type' => UserExportJobType::IMPORT_PREVIEW->value,
                'status' => UserExportJobStatus::QUEUED->value,
                'requester_guard' => $requesterGuard,
                'requester_id' => $requesterId,
                'requested_at' => now(),
            ]);
            $this->exports->persistRequest($job);

            GenerateUsersImportPreviewJob::dispatch($job->public_id, $filePath, $chunkSize, $tenantId, $override);

            return [
                'success' => true,
                'message' => __('user::app.import.preview_job_dispatched'),
                'data' => [
                    'job_id' => $job->public_id,
                    'status' => $job->status->name,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (Exception $e) {
            if (isset($filePath) && ! ($job->exists ?? false)) {
                Storage::disk('local')->delete($filePath);
            }

            return [
                'success' => false,
                'message' => __('user::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    // ── HandlesExcelImport configuration ──

    protected function importLangNamespace(): string
    {
        return 'user::app.import';
    }

    protected function importStorageDirectory(): string
    {
        return 'user_imports';
    }

    private function localRelationship(int $userId): TenantCustomer
    {
        return $this->customers->requireRelationship(app(TenantContextInterface::class)->id(), $userId);
    }
}

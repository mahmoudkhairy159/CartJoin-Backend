<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Models\Product;
use Modules\Subscription\App\Contracts\ApplicationCorrectionRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationDocumentRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationRepositoryInterface;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Models\MerchantOwnerSetup;
use Modules\Tenant\App\Models\Tenant;
use Prettus\Repository\Eloquent\BaseRepository;
use stdClass;

final class MerchantApplicationRepository extends BaseRepository implements ApplicationCorrectionRepositoryInterface, MerchantApplicationDocumentRepositoryInterface, MerchantApplicationRepositoryInterface
{
    public function model(): string
    {
        return MerchantApplication::class;
    }

    public function byKey(string $key): ?MerchantApplication
    {
        return $this->model->newQuery()->useWritePdo()->where('idempotency_key', $key)->first();
    }

    public function createApplication(array $data): MerchantApplication
    {
        $application = $this->model->create($data);
        if (! $application->exists) {
            throw new \RuntimeException('MerchantApplication write was rejected.');
        }

        return $application;
    }

    public function lookupStatus(string $reference, string $phone): int
    {
        $application = $this->byReferenceAndPhone($reference, $phone) ?? throw new ModelNotFoundException;
        if ($application->status === ApplicationStatus::PROVISIONED
            && ($application->tenant_id === null || Tenant::withoutActiveScope()->whereKey($application->tenant_id)->whereNotNull('archived_at')->exists())) {
            return ApplicationStatus::CLOSED->value;
        }

        return $application->status->value;
    }

    public function byReferenceAndPhone(string $reference, string $phone, bool $lock = false): ?MerchantApplication
    {
        return $this->model->newQuery()->where('reference', $reference)->where('phone', $phone)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    public function hasOutstandingUploads(int $applicationId): bool
    {
        return DB::table('merchant_application_documents')->where('application_id', $applicationId)
            ->where(fn ($query) => $query->whereNull('uploaded_at')->orWhereNull('storage_key'))
            ->exists();
    }

    public function assignedApplication(int $applicationId, int $reviewerId): MerchantApplication
    {
        return $this->model->newQuery()->where('source', MerchantApplication::SOURCE_PUBLIC_APPLICATION)
            ->where('reviewer_id', $reviewerId)->findOrFail($applicationId);
    }

    public function requestDocument(int $applicationId, string $reference, string $type): void
    {
        DB::table('merchant_application_documents')->insertOrIgnore([
            'application_id' => $applicationId, 'reference' => $reference, 'type' => $type,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function documentEntries(int $applicationId): array
    {
        return DB::table('merchant_application_documents')->where('application_id', $applicationId)
            ->orderBy('id')->get(['reference', 'type', 'uploaded_at', 'verified_at', 'legal_hold'])->all();
    }

    public function document(int $applicationId, string $reference, bool $lock = false): ?stdClass
    {
        return $this->documentQuery($applicationId, $reference)->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    public function recordUpload(int $applicationId, string $reference, string $key, string $digest): void
    {
        $this->documentQuery($applicationId, $reference)->update([
            'storage_key' => $key, 'sha256' => $digest, 'uploaded_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function verifyDocument(int $applicationId, string $reference): void
    {
        $this->documentQuery($applicationId, $reference)->update(['verified_at' => now(), 'updated_at' => now()]);
    }

    public function holdDocument(int $applicationId, string $reference, bool $hold): void
    {
        $this->documentQuery($applicationId, $reference)->update(['legal_hold' => (int) $hold]);
    }

    public function resetDocument(int $applicationId, string $reference): void
    {
        $this->documentQuery($applicationId, $reference)->update([
            'storage_key' => null, 'sha256' => null, 'uploaded_at' => null, 'verified_at' => null, 'updated_at' => now(),
        ]);
    }

    public function hasUnverifiedDocuments(int $applicationId): bool
    {
        return DB::table('merchant_application_documents')->where('application_id', $applicationId)
            ->whereNull('verified_at')->exists();
    }

    public function beginDocumentRetention(int $applicationId, DateTimeInterface $until): void
    {
        DB::table('merchant_application_documents')->where('application_id', $applicationId)
            ->whereNull('retention_ends_at')->update(['retention_ends_at' => $until]);
    }

    public function expiredDocumentCandidates(): iterable
    {
        return DB::table('merchant_application_documents')->where('legal_hold', 0)->whereNotNull('storage_key')
            ->where('retention_ends_at', '<=', now())->orderBy('id')->limit(50)->get(['application_id', 'reference']);
    }

    public function clearExpiredFile(int $applicationId, string $reference): void
    {
        $this->documentQuery($applicationId, $reference)->update(['storage_key' => null, 'sha256' => null]);
    }

    public function logDocumentAccess(int $applicationId, int $reviewerId, string $reference, string $action): void
    {
        DB::table('merchant_application_document_access')->insert([
            'application_id' => $applicationId, 'actor_id' => $reviewerId, 'reference' => $reference,
            'action' => $action, 'created_at' => now(),
        ]);
    }

    private function documentQuery(int $applicationId, string $reference): Builder
    {
        return DB::table('merchant_application_documents')->where('application_id', $applicationId)->where('reference', $reference);
    }

    public function registerOwnerSetup(MerchantApplication $application, int $ownerId): void
    {
        $setup = MerchantOwnerSetup::query()->create([
            'tenant_id' => $application->tenant_id,
            'application_id' => $application->id,
            'owner_id' => $ownerId,
        ]);
        if (! $setup->exists) {
            throw new \RuntimeException('MerchantOwnerSetup write was rejected.');
        }
    }

    public function applications(?int $status = null, int $perPage = 20): LengthAwarePaginator
    {
        return $this->model->newQuery()->where('source', MerchantApplication::SOURCE_PUBLIC_APPLICATION)
            ->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate($perPage);
    }

    public function lockDuplicateGroup(string $key, int $exceptId): ?MerchantApplication
    {
        DB::table('merchant_application_review_locks')->insertOrIgnore(['duplicate_key' => $key]);
        DB::table('merchant_application_review_locks')->where('duplicate_key', $key)->lockForUpdate()->first();

        return $this->model->newQuery()->where('duplicate_key', $key)->where('id', '<>', $exceptId)
            ->where('status', ApplicationStatus::PROVISIONED)->whereNotNull('tenant_id')->orderBy('id')->lockForUpdate()->first();
    }

    public function review(MerchantApplication $application, ?int $reviewerId, string $notes): void
    {
        DB::table('merchant_application_reviews')->insert(['application_id' => $application->id, 'actor_id' => $reviewerId,
            'revision' => $application->revision, 'status' => $application->status->value, 'notes' => $notes, 'created_at' => now()]);
    }

    public function reviews(int $id): array
    {
        $this->model->newQuery()->where('source', MerchantApplication::SOURCE_PUBLIC_APPLICATION)->findOrFail($id);

        return DB::table('merchant_application_reviews')->where('application_id', $id)->orderBy('revision')->get()->all();
    }

    public function lock(int $id): MerchantApplication
    {
        return $this->model->newQuery()->where('source', MerchantApplication::SOURCE_PUBLIC_APPLICATION)
            ->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function readiness(int $tenantId): array
    {
        if (! DB::table('tenants')->where('id', $tenantId)->exists()) {
            throw new ModelNotFoundException;
        }
        $settings = DB::table('tenant_settings')->where('tenant_id', $tenantId)->first();
        $owners = DB::table('tenant_admins')->where('tenant_id', $tenantId)->where('is_owner', 1)
            ->where('is_active', 1)->where('blocked', 0)->whereNull('deleted_by_user_at');
        $assisted = $this->model->newQuery()->where('tenant_id', $tenantId)->where('status', ApplicationStatus::PROVISIONED->value)->exists();

        return [
            'business_profile' => DB::table('tenant_translations')->where('tenant_id', $tenantId)->whereNotNull('name')->exists(),
            'owner_access' => $owners->whereNotNull('last_login_at')->when($assisted, fn ($query) => $query->whereNotNull('phone_verified_at'))->exists(),
            'currency' => (bool) $settings?->currency_id,
            'shipping_origin' => (bool) $settings?->shipping_origin_country_id,
            'payment_method' => DB::table('payment_gateways')->where('tenant_id', $tenantId)->where('is_active', 1)->exists(),
            'published_catalog' => Product::query()->where('products.tenant_id', $tenantId)->published()->exists(),
        ];
    }

    public function markLaunched(Tenant $tenant): void
    {
        if (! $tenant->forceFill(['launched_at' => now()])->save()) {
            throw new \RuntimeException('Tenant write was rejected.');
        }
    }

    public function saveDecision(MerchantApplication $application, array $changes): void
    {
        if (! $application->update($changes)) {
            throw new \RuntimeException('MerchantApplication write was rejected.');
        }
    }

    public function saveCorrection(MerchantApplication $application, array $changes): void
    {
        if (! $application->exists || ! $application->forceFill($changes)->save()) {
            throw new \RuntimeException('MerchantApplication write was rejected.');
        }
    }

    public function recordCorrectionFailure(MerchantApplication $application): void
    {
        if (! $application->exists || $application->increment('correction_attempts') !== 1) {
            throw new \RuntimeException('MerchantApplication write was rejected.');
        }
    }
}

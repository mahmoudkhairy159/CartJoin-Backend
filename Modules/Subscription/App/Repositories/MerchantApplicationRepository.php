<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Models\Product;
use Modules\Subscription\App\Contracts\ApplicationCorrectionRepositoryInterface;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Modules\Subscription\App\Models\MerchantOwnerSetup;
use Modules\Tenant\App\Models\Tenant;
use Prettus\Repository\Eloquent\BaseRepository;

final class MerchantApplicationRepository extends BaseRepository implements ApplicationCorrectionRepositoryInterface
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
        return $this->model->create($data);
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

    public function registerOwnerSetup(MerchantApplication $application, int $ownerId): void
    {
        MerchantOwnerSetup::query()->create([
            'tenant_id' => $application->tenant_id,
            'application_id' => $application->id,
            'owner_id' => $ownerId,
        ]);
    }

    public function applications(?int $status = null, int $perPage = 20)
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

    public function ownerMayLaunch(int $tenantId, int $ownerId): bool
    {
        return DB::table('tenant_admins')->where('tenant_id', $tenantId)->where('id', $ownerId)
            ->where('is_active', 1)->where('is_owner', 1)->where('blocked', 0)->whereNull('deleted_by_user_at')->exists();
    }
}

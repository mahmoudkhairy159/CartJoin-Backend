<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationLifecycleRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Modules\Subscription\App\Exceptions\OfferUnavailableException;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Repositories\MerchantApplicationRepository;
use Modules\Subscription\App\Repositories\SubscriptionRepository;
use Modules\Tenant\App\Contracts\MerchantLifecycleWriteInterface;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Enums\CommerceMode;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Contracts\TenantRoleServiceInterface;

final readonly class MerchantOnboardingService implements MerchantOnboardingServiceInterface
{
    public function __construct(private MerchantApplicationRepository $repository, private SubscriptionRepository $subscriptions,
        private SubscriptionServiceInterface $billing, private TenantServiceInterface $tenants, private TenantAdminServiceInterface $admins, private TenantRoleServiceInterface $roles) {}

    public function submit(array $data): MerchantApplication
    {
        $phone = PhoneNormalizer::normalizePhone($data['phone']);
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('subscription::billing.supported_phone_required')]);
        }
        $data['phone'] = $phone;
        $data['plan_id'] = isset($data['plan_id']) ? (int) $data['plan_id'] : null;

        try {
            return DB::transaction(function () use ($data): MerchantApplication {
                $existing = $this->repository->byKey($data['idempotency_key']);
                if ($existing !== null) {
                    return $this->replayApplication($existing, $data);
                }
                if ($data['plan_id'] !== null) {
                    $this->assertApplicationOffer($data['plan_id'], (int) $data['requested_mode']);
                }

                $application = $this->repository->createApplication([
                    ...$data,
                    'requested_offer' => ['plan_id' => $data['plan_id']],
                    'reference' => (string) Str::uuid(),
                    'status' => ApplicationStatus::SUBMITTED->value,
                ]);
                app(MerchantApplicationLifecycleRepositoryInterface::class)->submitted($application);

                return $application;
            }, 3);
        } catch (OfferUnavailableException|UniqueConstraintViolationException $error) {
            // A concurrent submission may commit while this request is checking the offer or inserting.
            $existing = $this->repository->byKey($data['idempotency_key']);
            if ($existing === null) {
                throw $error;
            }

            return $this->replayApplication($existing, $data);
        }
    }

    private function replayApplication(MerchantApplication $application, array $data): MerchantApplication
    {
        $requestedOffer = $application->requestedOffer() ?? ['plan_id' => $application->plan_id];
        $original = $requestedOffer + $application->only(['business_name', 'owner_name', 'phone', 'email', 'requested_mode']);
        foreach ($original as $field => $value) {
            if ((string) $value !== (string) ($data[$field] ?? '')) {
                throw ValidationException::withMessages(['idempotency_key' => __('subscription::billing.application_key_reused')]);
            }
        }

        return $application;
    }

    private function assertApplicationOffer(int $planId, int $mode): void
    {
        $plan = $this->subscriptions->planForAcquisition($planId);
        if ($mode === CommerceMode::MARKETPLACE->value && ! $plan->marketplace_enabled) {
            throw new OfferUnavailableException(__('subscription::billing.marketplace_offer_required'));
        }
    }

    public function lookupStatus(string $reference, string $phone): int
    {
        return $this->repository->lookupStatus($reference, PhoneNormalizer::normalizePhone($phone) ?? '');
    }

    public function applications(?int $status = null, int $perPage = 20)
    {
        return $this->repository->applications($status, $perPage);
    }

    public function approve(int $id, int $planId, int $reviewerId, string $notes): MerchantApplication
    {
        return app(TenantContextInterface::class)->central(fn () => DB::transaction(function () use ($id, $planId, $reviewerId, $notes): MerchantApplication {
            $application = $this->repository->lock($id);
            if ($application->status === ApplicationStatus::PROVISIONED) {
                if ((int) $application->plan_id !== $planId) {
                    throw ValidationException::withMessages(['plan_id' => 'This application was already provisioned with another package. Use a subscription change.']);
                }

                return $application;
            }
            if ($application->status === ApplicationStatus::REJECTED) {
                throw ValidationException::withMessages(['application' => 'A rejected application needs a fresh review application.']);
            }
            $requestedOffer = $application->requestedOffer();
            $this->assertApplicationOffer($planId, $application->requested_mode);
            // Public submission never provisions or grants access. Only an
            // authorized reviewer reaches this atomic, recoverable transaction.
            $code = 'cj-'.strtolower(Str::random(12));
            $tenant = $this->tenants->createOne(['code' => $code, 'type' => 1, 'phone' => $application->phone, 'email' => $application->email, 'is_active' => 1,
                'en' => ['name' => $application->business_name, 'slug' => $code], 'ar' => ['name' => $application->business_name, 'slug' => $code]]);
            $role = $this->roles->createOne(['tenant_id' => $tenant->id, 'permission_type' => 1,
                'en' => ['name' => 'Store owner', 'description' => 'Owner access'], 'ar' => ['name' => 'مالك المتجر', 'description' => 'وصول المالك']]);
            $this->admins->createOne(['tenant_id' => $tenant->id, 'role_id' => $role->id, 'name' => $application->owner_name, 'phone' => $application->phone,
                'email' => $application->email, 'password' => Str::random(64), 'is_active' => 1, 'blocked' => 0, 'is_owner' => 1]);
            $this->billing->enroll((int) $tenant->id, $planId);
            app(TenantSettingServiceInterface::class)->update((int) $tenant->id, ['vendor_marketplace_enabled' => $application->requested_mode === CommerceMode::MARKETPLACE->value]);
            $application->update(['status' => ApplicationStatus::PROVISIONED->value, 'tenant_id' => $tenant->id, 'plan_id' => $planId, 'requested_offer' => $requestedOffer,
                'reviewer_id' => $reviewerId, 'review_notes' => $notes, 'reviewed_at' => now()]);
            app(MerchantApplicationLifecycleRepositoryInterface::class)->provisioned($application);
            app(MerchantLifecycleWriteInterface::class)
                ->provisioned((int) $tenant->id, (int) $application->id, (int) $application->requested_mode);
            $this->subscriptions->audit((int) $tenant->id, 'merchant_provisioned', [
                'application_reference' => $application->reference,
                'reviewer_id' => $reviewerId,
                'requested_offer' => $requestedOffer,
                'approved_plan_id' => $planId,
            ]);

            return $application;
        }));
    }

    public function reject(int $id, int $reviewerId, string $notes): MerchantApplication
    {
        return DB::transaction(function () use ($id, $reviewerId, $notes): MerchantApplication {
            $application = $this->repository->lock($id);
            if ($application->status === ApplicationStatus::PROVISIONED) {
                throw ValidationException::withMessages(['application' => 'A provisioned store must use the servicing lifecycle.']);
            }
            $application->update(['status' => ApplicationStatus::REJECTED->value, 'reviewer_id' => $reviewerId, 'review_notes' => $notes, 'reviewed_at' => now()]);
            app(MerchantApplicationLifecycleRepositoryInterface::class)->rejected($application);

            return $application;
        });
    }

    public function readiness(int $tenantId): array
    {
        $steps = $this->repository->readiness($tenantId);
        $billing = $this->billing->overview($tenantId);
        $steps['package'] = $billing['subscription'] !== null;

        return ['tenant_id' => $tenantId, 'steps' => $steps, 'ready' => ! in_array(false, $steps, true),
            'provider_mode' => 'test_or_manual_until_live_access', 'owner_setup' => 'Use tenant password recovery to prove ownership and choose a password. No password is exposed in this API.'];
    }
}

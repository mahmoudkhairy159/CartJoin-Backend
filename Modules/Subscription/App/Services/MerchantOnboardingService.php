<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Repositories\MerchantApplicationRepository;
use Modules\Subscription\App\Repositories\SubscriptionRepository;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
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
            throw ValidationException::withMessages(['phone' => 'A supported phone number is required.']);
        }
        $data['phone'] = $phone;
        if (! empty($data['plan_id'])) {
            $plan = $this->subscriptions->plan((int) $data['plan_id'], true);
            if ((int) $data['requested_mode'] === 2 && ! $plan->marketplace_enabled) {
                throw ValidationException::withMessages(['plan_id' => 'This package does not enable Marketplace mode.']);
            }
        }

        return DB::transaction(function () use ($data): MerchantApplication {
            $existing = $this->repository->byKey($data['idempotency_key']);
            if ($existing !== null) {
                foreach (['business_name', 'owner_name', 'phone', 'email', 'requested_mode', 'plan_id'] as $field) {
                    if ((string) $existing->getAttribute($field) !== (string) ($data[$field] ?? '')) {
                        throw ValidationException::withMessages(['idempotency_key' => 'This request key was used with different application details.']);
                    }
                }

                return $existing;
            }

            return $this->repository->createApplication([...$data, 'reference' => (string) Str::uuid(), 'status' => ApplicationStatus::SUBMITTED->value]);
        });
    }

    public function lookupStatus(string $reference, string $phone): int
    {
        return $this->repository->lookupStatus($reference, PhoneNormalizer::normalizePhone($phone) ?? '');
    }

    public function applications(?int $status = null)
    {
        return $this->repository->applications($status);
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
            $plan = $this->subscriptions->plan($planId, true);
            if ($application->requested_mode === 2 && ! $plan->marketplace_enabled) {
                throw ValidationException::withMessages(['plan_id' => 'Marketplace requires an eligible package.']);
            }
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
            app(TenantSettingServiceInterface::class)->update((int) $tenant->id, ['vendor_marketplace_enabled' => $application->requested_mode === 2]);
            $application->update(['status' => ApplicationStatus::PROVISIONED->value, 'tenant_id' => $tenant->id, 'plan_id' => $planId,
                'reviewer_id' => $reviewerId, 'review_notes' => $notes, 'reviewed_at' => now()]);
            $this->subscriptions->audit((int) $tenant->id, 'merchant_provisioned', ['application_reference' => $application->reference, 'reviewer_id' => $reviewerId]);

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

<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationLifecycleRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Modules\Subscription\App\Exceptions\OfferUnavailableException;
use Modules\Subscription\App\Jobs\SendApplicationDecisionNotice;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Support\ApplicationDuplicateKey;
use Modules\Subscription\App\Support\BillingEnvironment;
use Modules\Tenant\App\Contracts\MerchantLifecycleWriteInterface;
use Modules\Tenant\App\Contracts\TenantRepositoryInterface;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Enums\CommerceMode;
use Modules\Tenant\App\Exceptions\TenantLifecycleConflict;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Contracts\TenantRoleServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class MerchantOnboardingService implements MerchantOnboardingServiceInterface
{
    public function __construct(
        private MerchantApplicationRepositoryInterface $repository,
        private SubscriptionRepositoryInterface $subscriptions,
        private SubscriptionServiceInterface $billing,
        private TenantServiceInterface $tenants,
        private TenantAdminServiceInterface $admins,
        private TenantRoleServiceInterface $roles,
        private TenantRepositoryInterface $tenantRepository,
    ) {}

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
                    'duplicate_key' => ApplicationDuplicateKey::make($data['business_name'], $data['phone']),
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
        $original = $requestedOffer + ($application->submission_snapshot ?? $application->only(['business_name', 'owner_name', 'phone', 'email', 'requested_mode']));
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

    public function approve(int $id, int $planId, int $reviewerId, string $notes, ?int $revision = null, ?string $duplicateOverride = null): MerchantApplication
    {
        return app(TenantContextInterface::class)->central(fn () => DB::transaction(function () use ($id, $planId, $reviewerId, $notes, $revision, $duplicateOverride): MerchantApplication {
            $application = $this->repository->lock($id);
            if ($application->status === ApplicationStatus::PROVISIONED && $application->tenant_id === null) {
                throw ValidationException::withMessages(['application' => __('subscription::lifecycle.application_closed')]);
            }

            if ($application->status === ApplicationStatus::PROVISIONED) {
                if ((int) $application->plan_id !== $planId) {
                    throw ValidationException::withMessages(['plan_id' => 'This application was already provisioned with another package. Use a subscription change.']);
                }

                return $application;
            }
            if (! in_array($application->status, [ApplicationStatus::SUBMITTED, ApplicationStatus::UNDER_REVIEW, ApplicationStatus::APPROVED], true)) {
                throw ValidationException::withMessages(['application' => 'A rejected application needs a fresh review application.']);
            }
            $this->checkReviewRevision($application, $reviewerId, $revision);
            $key = $application->duplicate_key ?? ApplicationDuplicateKey::make($application->business_name, $application->phone);
            if ($this->repository->lockDuplicateGroup($key, $id) && trim($duplicateOverride ?? '') === '') {
                throw ValidationException::withMessages(['duplicate_override' => __('subscription::app.duplicate-application')]);
            }
            if ($duplicateOverride !== null) {
                $notes .= "\n".__('subscription::app.duplicate-override').' '.$duplicateOverride;
            }
            $requestedId = $application->requestedOffer()['plan_id'] ?? null;
            if ($requestedId !== null && (int) $requestedId !== $planId && (int) $application->accepted_offer_plan_id !== $planId
                && $this->hasMaterialOfferChange((int) $requestedId, $planId)) {
                $this->assertApplicationOffer($planId, (int) $application->requested_mode);
                $this->repository->saveDecision($application, ['pending_offer_plan_id' => $planId, 'status' => ApplicationStatus::CHANGES_REQUESTED,
                    'reviewer_id' => $reviewerId, 'review_notes' => $notes, 'reviewed_at' => now(), 'revision' => $application->revision + 1]);
                $this->repository->review($application, $reviewerId, $notes);
                $this->notifyApplicationDecision($application);

                return $application;
            }
            app(MerchantApplicationDocuments::class)->finish($id, approved: true);
            $application->revision++;
            // Public submission never provisions or grants access. Only an
            // authorized reviewer reaches this atomic, recoverable transaction.
            $code = 'cj-'.strtolower(Str::random(12));
            $this->provision($application, ['code' => $code, 'type' => 1, 'phone' => $application->phone, 'email' => $application->email, 'is_active' => 1,
                'en' => ['name' => $application->business_name, 'slug' => $code], 'ar' => ['name' => $application->business_name, 'slug' => $code]], $planId, $reviewerId, $notes);

            $this->repository->review($application, $reviewerId, $notes);
            $this->notifyApplicationDecision($application);

            return $application;
        }, 3));
    }

    public function provisionFromPlatform(array $data, int $reviewerId, string $idempotencyKey): array
    {
        $ownerPhone = PhoneNormalizer::normalizePhone($data['owner']['phone']);
        if ($ownerPhone === null) {
            throw ValidationException::withMessages(['owner.phone' => __('subscription::billing.supported_phone_required')]);
        }

        $owner = ['name' => $data['owner']['name'], 'phone' => $ownerPhone, 'email' => $data['owner']['email'] ?? null];
        $planId = (int) $data['plan_id'];
        $marketMode = (int) ($data['commerce_mode'] ?? CommerceMode::STORE->value);
        $tenantData = Arr::except($data, ['owner', 'plan_id', 'commerce_mode']);
        $tenantData['is_active'] = 1;
        $tenantData['type'] = (int) $tenantData['type'];
        $payload = $tenantData;
        if (($payload['image'] ?? null) instanceof UploadedFile) {
            $payload['image'] = hash_file('sha256', $payload['image']->getPathname());
        }
        $fingerprint = hash('sha256', json_encode(Arr::sortRecursive([
            'tenant' => $payload, 'owner' => $owner, 'plan_id' => $planId, 'commerce_mode' => $marketMode,
        ]), JSON_THROW_ON_ERROR));
        $tenantKey = 'admin:'.$reviewerId.':'.$idempotencyKey;
        $applicationKey = 'provision:'.$tenantKey;

        return app(TenantContextInterface::class)->central(function () use ($applicationKey, $tenantKey, $fingerprint, $owner, $tenantData, $planId, $marketMode, $reviewerId): array {
            try {
                return DB::transaction(function () use ($applicationKey, $tenantKey, $fingerprint, $owner, $tenantData, $planId, $marketMode, $reviewerId): array {
                    $existing = $this->repository->byKey($applicationKey);
                    if ($existing !== null) {
                        return $this->platformProvisioningResult($existing, $fingerprint);
                    }
                    if ($this->tenantRepository->findByProvisioningKey($tenantKey) !== null) {
                        throw new TenantLifecycleConflict('provisioning_key_reused');
                    }
                    if ($this->tenantRepository->provisioningConflicts($tenantData) !== []) {
                        throw ValidationException::withMessages(['code' => __('validation.unique', ['attribute' => 'code'])]);
                    }

                    $application = $this->repository->createApplication([
                        'reference' => (string) Str::uuid(),
                        'idempotency_key' => $applicationKey,
                        'source' => MerchantApplication::SOURCE_PLATFORM_PROVISIONING,
                        'provisioning_fingerprint' => $fingerprint,
                        'business_name' => $tenantData['en']['name'] ?? $tenantData['ar']['name'],
                        'owner_name' => $owner['name'],
                        'phone' => $owner['phone'],
                        'email' => $owner['email'],
                        'requested_mode' => $marketMode,
                        'requested_offer' => ['plan_id' => $planId],
                        'status' => ApplicationStatus::APPROVED->value,
                    ]);
                    $this->provision($application, [...$tenantData, 'provisioning_key' => $tenantKey, 'provisioning_fingerprint' => $fingerprint], $planId, $reviewerId);

                    return $this->platformProvisioningResult($application, $fingerprint);
                }, 3);
            } catch (\Exception $exception) {
                // A concurrent retry can insert the application before this request obtains the unique key.
                $existing = $this->repository->byKey($applicationKey);
                if ($existing !== null) {
                    return $this->platformProvisioningResult($existing, $fingerprint);
                }
                if ($this->tenantRepository->findByProvisioningKey($tenantKey) !== null) {
                    throw new TenantLifecycleConflict('provisioning_key_reused');
                }
                if ($this->tenantRepository->provisioningConflicts($tenantData) !== []) {
                    throw ValidationException::withMessages(['code' => __('validation.unique', ['attribute' => 'code'])]);
                }

                throw $exception;
            }
        });
    }

    private function platformProvisioningResult(MerchantApplication $application, string $fingerprint): array
    {
        if (! hash_equals($application->provisioning_fingerprint ?? '', $fingerprint)) {
            throw new TenantLifecycleConflict('provisioning_key_reused');
        }
        if ($application->tenant_id === null) {
            throw ValidationException::withMessages(['application' => __('subscription::lifecycle.application_closed')]);
        }

        $tenant = $this->tenantRepository->lifecycleTenant((int) $application->tenant_id);

        return ['tenant' => $tenant, 'onboarding' => $this->readiness((int) $tenant->id), 'owner_setup_reference' => $application->reference];
    }

    private function provision(MerchantApplication $application, array $tenantData, int $planId, int $reviewerId, ?string $notes = null): void
    {
        $requestedOffer = $application->requestedOffer();
        $this->assertApplicationOffer($planId, $application->requested_mode);
        $tenant = $this->tenants->createOne($tenantData);
        $tenantId = (int) $tenant->id;
        if (($tenantData['image'] ?? null) instanceof UploadedFile && $tenant->image !== null) {
            DB::afterRollBack(fn () => $tenant->deleteFile($tenant->image));
        }

        $settings = app(TenantSettingServiceInterface::class);
        // Require settings in the provisioning transaction even if the general tenant observer could only log a failure.
        $settings->provision($tenantId);
        $role = $this->roles->createOne(['tenant_id' => $tenantId, 'permission_type' => 'all',
            'en' => ['name' => 'Store owner', 'description' => 'Owner access'], 'ar' => ['name' => 'مالك المتجر', 'description' => 'وصول المالك']]);
        $owner = $this->admins->createOne(['tenant_id' => $tenantId, 'role_id' => $role->id, 'name' => $application->owner_name, 'phone' => $application->phone,
            'email' => $application->email, 'password' => Str::random(64), 'is_active' => 1, 'blocked' => 0, 'is_owner' => 1], includeRequestImage: false);
        $this->billing->enroll($tenantId, $planId);
        $settings->update($tenantId, ['vendor_marketplace_enabled' => $application->requested_mode === CommerceMode::MARKETPLACE->value]);
        $this->repository->saveDecision($application, ['status' => ApplicationStatus::PROVISIONED->value, 'tenant_id' => $tenantId, 'plan_id' => $planId, 'requested_offer' => $requestedOffer,
            'reviewer_id' => $reviewerId, 'review_notes' => $notes, 'reviewed_at' => now()]);
        $this->repository->registerOwnerSetup($application, (int) $owner->id);

        if ($application->source === MerchantApplication::SOURCE_PUBLIC_APPLICATION) {
            app(MerchantApplicationLifecycleRepositoryInterface::class)->provisioned($application);
            app(MerchantLifecycleWriteInterface::class)->provisioned($tenantId, (int) $application->id, $application->requested_mode);
        }

        $this->subscriptions->audit($tenantId, 'merchant_provisioned', [
            'application_reference' => $application->reference,
            'reviewer_id' => $reviewerId,
            'requested_offer' => $requestedOffer,
            'approved_plan_id' => $planId,
            'source' => $application->source,
        ]);
    }

    public function reject(int $id, int $reviewerId, string $notes, ?int $revision = null): MerchantApplication
    {
        return DB::transaction(function () use ($id, $reviewerId, $notes, $revision): MerchantApplication {
            $application = $this->repository->lock($id);
            if ($application->status === ApplicationStatus::PROVISIONED) {
                throw ValidationException::withMessages(['application' => 'A provisioned store must use the servicing lifecycle.']);
            }
            if ($application->status === ApplicationStatus::REJECTED) {
                return $application;
            }
            $this->checkReviewRevision($application, $reviewerId, $revision);
            if (! in_array($application->status, [ApplicationStatus::SUBMITTED, ApplicationStatus::UNDER_REVIEW, ApplicationStatus::APPROVED], true)) {
                throw ValidationException::withMessages(['application' => __('subscription::app.application-review-changed')]);
            }
            app(MerchantApplicationDocuments::class)->finish($id, approved: false);
            $application->revision++;
            $this->repository->saveDecision($application, ['status' => ApplicationStatus::REJECTED->value, 'reviewer_id' => $reviewerId, 'review_notes' => $notes, 'reviewed_at' => now()]);
            $this->repository->review($application, $reviewerId, $notes);
            app(MerchantApplicationLifecycleRepositoryInterface::class)->rejected($application);
            $this->notifyApplicationDecision($application);

            return $application;
        });
    }

    public function requestCorrections(int $id, int $reviewerId, int $revision, string $notes): MerchantApplication
    {
        return DB::transaction(function () use ($id, $reviewerId, $revision, $notes): MerchantApplication {
            $application = $this->repository->lock($id);
            $this->checkReviewRevision($application, $reviewerId, $revision);
            if (! in_array($application->status, [ApplicationStatus::SUBMITTED, ApplicationStatus::UNDER_REVIEW], true)) {
                throw ValidationException::withMessages(['application' => __('subscription::lifecycle.application_closed')]);
            }
            $this->repository->saveDecision($application, ['status' => ApplicationStatus::CHANGES_REQUESTED, 'reviewer_id' => $reviewerId,
                'review_notes' => $notes, 'correction_message' => $notes, 'reviewed_at' => now(), 'revision' => $revision + 1]);
            $this->repository->review($application, $reviewerId, $notes);
            $this->notifyApplicationDecision($application);

            return $application;
        }, 3);
    }

    public function linkDuplicate(int $id, int $reviewerId, int $revision, string $notes): MerchantApplication
    {
        return DB::transaction(function () use ($id, $reviewerId, $revision, $notes): MerchantApplication {
            $application = $this->repository->lock($id);
            $this->checkReviewRevision($application, $reviewerId, $revision);
            if (! in_array($application->status, [ApplicationStatus::SUBMITTED, ApplicationStatus::UNDER_REVIEW, ApplicationStatus::CHANGES_REQUESTED], true)) {
                throw ValidationException::withMessages(['application' => __('subscription::lifecycle.application_closed')]);
            }
            $key = $application->duplicate_key ?? ApplicationDuplicateKey::make($application->business_name, $application->phone);
            $existing = $this->repository->lockDuplicateGroup($key, $id);
            abort_unless($existing !== null, 422);
            app(MerchantApplicationDocuments::class)->finish($id, approved: false);
            $this->repository->saveDecision($application, ['linked_application_id' => $existing->id, 'status' => ApplicationStatus::CLOSED,
                'reviewer_id' => $reviewerId, 'review_notes' => $notes, 'reviewed_at' => now(), 'revision' => $revision + 1]);
            $this->repository->review($application, $reviewerId, $notes);
            $this->notifyApplicationDecision($application);

            return $application;
        }, 3);
    }

    public function claim(int $id, int $reviewerId, int $revision): MerchantApplication
    {
        return DB::transaction(function () use ($id, $reviewerId, $revision): MerchantApplication {
            $application = $this->repository->lock($id);
            $this->checkReviewRevision($application, $reviewerId, $revision);
            if ($application->status !== ApplicationStatus::SUBMITTED) {
                throw ValidationException::withMessages(['application' => __('subscription::lifecycle.application_closed')]);
            }
            $this->repository->saveDecision($application, ['status' => ApplicationStatus::UNDER_REVIEW,
                'reviewer_id' => $reviewerId, 'revision' => $revision + 1]);
            $this->repository->review($application, $reviewerId, '');

            return $application;
        }, 3);
    }

    public function reviews(int $id): array
    {
        return $this->repository->reviews($id);
    }

    private function notifyApplicationDecision(MerchantApplication $application): void
    {
        if (filled($application->email) && config('subscription.application_email_enabled')) {
            SendApplicationDecisionNotice::dispatch((int) $application->id, (int) $application->revision)->afterCommit();
        }
    }

    private function hasMaterialOfferChange(int $from, int $to): bool
    {
        $old = $this->subscriptions->plan($from);
        $new = $this->subscriptions->planForAcquisition($to);
        $terms = ['price', 'currency_code', 'billing_cycle', 'trial_days', 'grace_days', 'marketplace_enabled',
            'max_staff', 'max_products', 'max_vendors', 'max_branches', 'max_orders'];

        return $old->only($terms) !== $new->only($terms)
            || array_diff($old->effectiveFeatureKeys(), $new->effectiveFeatureKeys()) !== []
            || array_diff($new->effectiveFeatureKeys(), $old->effectiveFeatureKeys()) !== [];
    }

    private function checkReviewRevision(MerchantApplication $application, int $reviewerId, ?int $revision): void
    {
        if (($revision !== null && $revision !== (int) $application->revision)
            || ($application->status === ApplicationStatus::UNDER_REVIEW && (int) $application->reviewer_id !== $reviewerId)) {
            throw ValidationException::withMessages(['revision' => __('subscription::app.application-review-changed')]);
        }
    }

    public function readiness(int $tenantId): array
    {
        $tenant = $this->tenantRepository->lifecycleTenant($tenantId);
        $steps = $this->repository->readiness($tenantId);
        $billing = $this->billing->overview($tenantId);
        $steps['package'] = $billing['subscription'] !== null;
        $steps['active_term'] = $steps['package'] && $billing['new_sales_allowed'];
        $ready = ! in_array(false, $steps, true);
        $currency = (string) $billing['subscription']?->plan?->currency_code;

        return ['tenant_id' => $tenantId, 'steps' => $steps, 'ready' => $ready,
            'launch_required' => (bool) $tenant->launch_required, 'launched_at' => $tenant->launched_at?->toIso8601String(),
            'can_launch' => $tenant->awaitsLaunch() && $tenant->lifecycleState() === 'active' && $ready,
            'provider_mode' => BillingEnvironment::livePaymentsAvailable($currency) ? 'live_paymob' : 'test_or_manual_until_live_access',
            'owner_setup' => __('subscription::lifecycle.owner_setup_instructions')];
    }

    public function launch(int $tenantId, TenantAdmin $actor): array
    {
        return DB::transaction(function () use ($tenantId, $actor): array {
            $tenant = $this->tenantRepository->lifecycleTenant($tenantId, lock: true);
            if (! $this->tenantRepository->isActiveOwner($tenantId, (int) $actor->id)) {
                throw new AuthorizationException;
            }

            $state = $this->readiness($tenantId);
            if (! $tenant->awaitsLaunch()) {
                return $state;
            }
            if (! $state['can_launch']) {
                throw ValidationException::withMessages(['steps' => array_keys(array_filter($state['steps'], fn (bool $passed): bool => ! $passed))]);
            }

            $this->repository->markLaunched($tenant);
            app(AuditLogServiceInterface::class)->recordTransactional($tenantId, 'merchant.storefront_launched', $tenant, ['steps' => $state['steps']], $actor);

            return $this->readiness($tenantId);
        }, 3);
    }
}

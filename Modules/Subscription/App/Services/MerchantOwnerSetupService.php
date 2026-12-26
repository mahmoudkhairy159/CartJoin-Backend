<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use App\Services\SmsMisrOtpSender;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Auth\App\Support\OtpHash;
use Modules\Subscription\App\Contracts\MerchantApplicationRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantOwnerSetupRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantOwnerSetupServiceInterface;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Modules\Subscription\App\Jobs\DeliverMerchantOwnerSetupCode;
use Modules\Subscription\App\Models\MerchantOwnerSetup;

final readonly class MerchantOwnerSetupService implements MerchantOwnerSetupServiceInterface
{
    public function __construct(
        private MerchantApplicationRepositoryInterface $applications,
        private MerchantOwnerSetupRepositoryInterface $setups,
        private SmsMisrOtpSender $sms,
        private AuditLogServiceInterface $audit,
    ) {}

    public function challenge(string $reference, string $phone): array
    {
        $challengeId = (string) Str::uuid();
        $expiresAt = now()->addMinutes(10)->startOfSecond();
        $phone = PhoneNormalizer::normalizePhone($phone);

        return DB::transaction(function () use ($reference, $phone, $challengeId, $expiresAt): array {
            $accepted = ['challenge_id' => $challengeId, 'expires_at' => $expiresAt->toIso8601String(), 'delivery_state' => 'queued'];
            $application = $phone === null ? null : $this->applications->byReferenceAndPhone($reference, $phone, lock: true);
            if ($application?->status !== ApplicationStatus::PROVISIONED || $application->tenant_id === null
                || $this->setups->activeTenant((int) $application->tenant_id) === null) {
                return $accepted;
            }

            $tenantId = (int) $application->tenant_id;
            $setup = $this->setups->findByApplication($application);
            $owner = $this->setups->owner($tenantId, $phone, $setup === null ? null : (int) $setup->owner_id);
            if ($owner === null || $setup?->completed_at !== null) {
                return $accepted;
            }

            if ($setup === null) {
                $this->applications->registerOwnerSetup($application, (int) $owner->id);
                $setup = $this->setups->findByApplication($application);
            }

            $recent = $setup->expires_at?->isFuture() && $setup->updated_at->gt(now()->subMinute());
            if ($recent) {
                return ['challenge_id' => $setup->challenge_id, 'expires_at' => $setup->expires_at->toIso8601String(), 'delivery_state' => $setup->deliveryState()];
            }

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $setup->update(['challenge_id' => $challengeId, 'otp_hash' => OtpHash::make($code), 'attempts' => 0,
                'delivery_status' => MerchantOwnerSetup::QUEUED, 'expires_at' => $expiresAt]);

            DeliverMerchantOwnerSetupCode::dispatch($tenantId, (int) $setup->id, $challengeId, $code)->afterCommit();

            return $accepted;
        }, 3);
    }

    public function complete(string $reference, string $phone, string $challengeId, string $code, string $password): array
    {
        $phone = PhoneNormalizer::normalizePhone($phone);
        $workspace = DB::transaction(function () use ($reference, $phone, $challengeId, $code, $password): ?array {
            $application = $phone === null ? null : $this->applications->byReferenceAndPhone($reference, $phone, lock: true);
            if ($application?->status !== ApplicationStatus::PROVISIONED || $application->tenant_id === null) {
                return null;
            }

            $tenantId = (int) $application->tenant_id;
            $tenant = $this->setups->activeTenant($tenantId, lock: true);
            $setup = $this->setups->findByApplication($application);
            if ($tenant === null || $setup === null || $setup->challenge_id !== $challengeId
                || $setup->delivery_status !== MerchantOwnerSetup::SENT || ! $setup->expires_at?->isFuture() || $setup->attempts >= 5) {
                return null;
            }

            if (! OtpHash::matches($code, $setup->otp_hash)) {
                $setup->increment('attempts');

                return null;
            }

            $owner = $this->setups->owner($tenantId, $phone, (int) $setup->owner_id, lock: true);
            if ($owner === null) {
                return null;
            }

            $dashboardUrl = (string) config('subscription.dashboard_url');
            $target = parse_url($dashboardUrl);
            $workspace = ['tenant_id' => $tenantId, 'tenant_code' => $tenant->code];
            if (filter_var($dashboardUrl, FILTER_VALIDATE_URL) !== false && ($target['scheme'] ?? null) === 'https'
                && ! isset($target['user']) && ! isset($target['pass']) && ! isset($target['query']) && ! isset($target['fragment'])) {
                $workspace['dashboard_url'] = $dashboardUrl;
            }

            if ($setup->completed_at !== null) {
                return Hash::check($password, $owner->getAuthPassword()) ? $workspace : null;
            }

            $owner->forceFill(['password' => $password, 'phone_verified_at' => now()])->saveOrFail();
            $setup->update(['completed_at' => now()]);
            $this->audit->recordTransactional($tenantId, 'merchant.owner_setup_completed', $owner, ['application_id' => $application->id], $owner);

            return $workspace;
        }, 3);

        return $workspace ?? throw ValidationException::withMessages(['code' => __('subscription::lifecycle.invalid_owner_setup_code')]);
    }

    public function deliver(int $tenantId, int $setupId, string $challengeId, string $code): void
    {
        DB::transaction(function () use ($tenantId, $setupId, $challengeId, $code): void {
            $setup = $this->setups->findByOwnedId($tenantId, $setupId);
            if ($setup === null || $setup->challenge_id !== $challengeId || $setup->delivery_status !== MerchantOwnerSetup::QUEUED
                || ! $setup->expires_at?->isFuture()) {
                return;
            }

            $phone = $this->setups->deliveryPhone($setup);
            $sent = $phone !== null && $this->setups->owner($tenantId, $phone, (int) $setup->owner_id) !== null
                && $this->sms->send($phone, $code);
            $setup->update(['delivery_status' => $sent ? MerchantOwnerSetup::SENT : MerchantOwnerSetup::FAILED]);
        });
    }
}

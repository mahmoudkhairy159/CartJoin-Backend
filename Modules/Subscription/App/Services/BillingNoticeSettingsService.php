<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Subscription\App\Contracts\BillingNoticeRepositoryInterface;
use Modules\Subscription\App\Contracts\BillingNoticeSettingsServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionRepositoryInterface;
use Modules\Subscription\App\Enums\BillingNoticeMode;
use Modules\Subscription\App\Jobs\SendBillingEmailChallengeJob;
use Modules\Subscription\App\Mail\BillingMessage;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class BillingNoticeSettingsService implements BillingNoticeSettingsServiceInterface
{
    public function __construct(private BillingNoticeRepositoryInterface $repository, private SubscriptionRepositoryInterface $subscriptions) {}

    public function settings(int $tenantId, int $adminId): array
    {
        $actor = $this->account($tenantId, $adminId);
        $canManage = (bool) $actor->is_owner && $actor->hasPermission('subscriptions.manage');
        $delegateIds = $this->repository->delegateIds($tenantId);
        $address = self::address($actor);
        $emailStatus = match (true) {
            $address === null => 'missing',
            $this->verifiedHash($actor) !== null => 'verified',
            default => 'unverified',
        };

        return [
            'mode' => $this->repository->mode($tenantId)->value,
            'can_manage' => $canManage,
            'email_enabled' => self::emailEnabled(),
            'can_verify' => $address !== null && self::emailEnabled() && ($actor->is_owner || in_array($adminId, $delegateIds, true)),
            'email_status' => $emailStatus,
            'delegates' => $canManage ? $this->possibleDelegates($tenantId)->map(fn (TenantAdmin $delegate): array => [
                'id' => (int) $delegate->id,
                'name' => $delegate->name,
                'selected' => in_array((int) $delegate->id, $delegateIds, true),
            ])->values()->all() : [],
        ];
    }

    public function update(int $tenantId, int $adminId, BillingNoticeMode $mode, array $delegateIds): array
    {
        return DB::transaction(function () use ($tenantId, $adminId, $mode, $delegateIds): array {
            $this->repository->lockTenant($tenantId);
            $actor = $this->account($tenantId, $adminId);
            if (! $actor->is_owner || ! $actor->hasPermission('subscriptions.manage')) {
                throw new AuthorizationException;
            }

            $eligible = $this->possibleDelegates($tenantId)->modelKeys();
            if (array_diff($delegateIds, $eligible) !== []) {
                throw new ModelNotFoundException;
            }
            $before = $this->repository->delegateIds($tenantId);
            if ($mode !== $this->repository->mode($tenantId) || array_diff($delegateIds, $before) !== [] || array_diff($before, $delegateIds) !== []) {
                $this->repository->updateSettings($tenantId, $mode, $delegateIds);
                $this->subscriptions->audit($tenantId, 'notice_settings_updated', ['mode' => $mode->value, 'delegate_ids' => $delegateIds]);
            }

            return $this->settings($tenantId, $adminId);
        });
    }

    public function challenge(int $tenantId, int $adminId): array
    {
        DB::transaction(function () use ($tenantId, $adminId): void {
            $this->repository->lockTenant($tenantId);
            $account = $this->account($tenantId, $adminId);
            $address = $this->requireVerificationEligibility($account);
            if ($this->verifiedHash($account) !== null) {
                return;
            }
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $challengeId = (string) Str::uuid();
            $this->repository->saveAddressProof($tenantId, $adminId, [
                'address_hash' => self::addressHash($address),
                'challenge_id' => $challengeId,
                'challenge_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(10),
                'verified_at' => null,
                'failed_attempts' => 0,
            ]);
            SendBillingEmailChallengeJob::dispatch($tenantId, $adminId, $challengeId, $code)->afterCommit();
        });

        return $this->settings($tenantId, $adminId);
    }

    public function verify(int $tenantId, int $adminId, string $code): array
    {
        $accepted = DB::transaction(function () use ($tenantId, $adminId, $code): bool {
            $this->repository->lockTenant($tenantId);
            $account = $this->account($tenantId, $adminId);
            $address = $this->requireVerificationEligibility($account);
            $proof = $this->repository->addressProof($tenantId, $adminId);
            if (! $this->liveChallenge($proof, $address)) {
                return false;
            }
            if (! Hash::check($code, $proof->challenge_hash)) {
                $this->repository->saveAddressProof($tenantId, $adminId, ['address_hash' => $proof->address_hash, 'failed_attempts' => (int) $proof->failed_attempts + 1]);

                return false;
            }

            $this->repository->saveAddressProof($tenantId, $adminId, [
                'address_hash' => $proof->address_hash,
                'verified_at' => now(),
                'challenge_id' => null,
                'challenge_hash' => null,
                'expires_at' => null,
                'failed_attempts' => 0,
            ]);

            return true;
        });
        if (! $accepted) {
            throw ValidationException::withMessages(['code' => __('subscription::notices.invalid_code')]);
        }

        return $this->settings($tenantId, $adminId);
    }

    public function sendChallenge(int $tenantId, int $adminId, string $challengeId, string $code): void
    {
        $account = $this->repository->eligibleAccount($tenantId, $adminId);
        if (! self::emailEnabled() || $account === null || ! $this->isRecipient($account)) {
            return;
        }
        $address = self::address($account);
        $proof = $this->repository->addressProof($tenantId, $adminId);
        if ($address === null || ! $this->liveChallenge($proof, $address) || $proof->challenge_id !== $challengeId) {
            return;
        }

        $locale = self::locale($account);
        try {
            Mail::to($address)->send(new BillingMessage(
                trans('subscription::notices.verification_title', [], $locale),
                trans('subscription::notices.verification_body', ['code' => $code], $locale),
                $locale,
            ));
        } catch (\Throwable) {
            // Mailer diagnostics may contain the recipient address or verification code.
            logger()->warning('Billing email verification transport failed.', ['tenant_id' => $tenantId, 'admin_id' => $adminId]);
        }
    }

    public function canReceive(int $tenantId, int $adminId): bool
    {
        $account = $this->repository->eligibleAccount($tenantId, $adminId);

        return $account !== null && $this->isRecipient($account);
    }

    public function isRecipient(TenantAdmin $account): bool
    {
        return $this->canReadBilling($account) && ($account->is_owner
                || in_array((int) $account->id, $this->repository->delegateIds((int) $account->tenant_id), true));
    }

    public function verifiedHash(TenantAdmin $account): ?string
    {
        $address = self::address($account);
        if ($address === null) {
            return null;
        }
        $proof = $this->repository->addressProof((int) $account->tenant_id, (int) $account->id);
        $hash = self::addressHash($address);

        return $proof?->verified_at !== null && hash_equals($proof->address_hash, $hash) ? $hash : null;
    }

    public static function emailEnabled(): bool
    {
        if (! config('subscription.mail_enabled', false)) {
            return false;
        }
        $transport = config('mail.mailers.'.config('mail.default').'.transport');

        return app()->environment(['local', 'testing']) || ($transport !== null && ! in_array($transport, ['array', 'log'], true));
    }

    public static function locale(TenantAdmin $account): string
    {
        return preg_match('/^ar(?:[-_]|$)/i', (string) $account->profile?->preferred_locale) === 1 ? 'ar' : 'en';
    }

    public static function address(TenantAdmin $account): ?string
    {
        $address = trim((string) $account->email);

        return filter_var($address, FILTER_VALIDATE_EMAIL) === false ? null : $address;
    }

    private static function addressHash(string $address): string
    {
        return hash_hmac('sha256', mb_strtolower($address), (string) config('app.key'));
    }

    private function account(int $tenantId, int $adminId): TenantAdmin
    {
        $account = $this->repository->eligibleAccount($tenantId, $adminId) ?? throw new ModelNotFoundException;
        if (! $this->canReadBilling($account)) {
            throw new AuthorizationException;
        }

        return $account;
    }

    private function canReadBilling(TenantAdmin $account): bool
    {
        return $account->role !== null && (int) $account->role->tenant_id === (int) $account->tenant_id && $account->hasPermission('subscriptions.show');
    }

    private function possibleDelegates(int $tenantId): Collection
    {
        return $this->repository->eligibleAccounts($tenantId)->filter(fn (TenantAdmin $account): bool => ! $account->is_owner && $this->canReadBilling($account));
    }

    private function requireVerificationEligibility(TenantAdmin $account): string
    {
        if (! $this->isRecipient($account)) {
            throw new AuthorizationException;
        }

        $address = self::address($account);

        return self::emailEnabled() && $address !== null
            ? $address
            : throw ValidationException::withMessages(['email' => __('subscription::notices.verification_unavailable')]);
    }

    private function liveChallenge(?object $proof, string $address): bool
    {
        return $proof !== null && $proof->challenge_hash !== null && $proof->challenge_id !== null
            && (int) $proof->failed_attempts < 5 && Carbon::parse($proof->expires_at)->isFuture()
            && hash_equals($proof->address_hash, self::addressHash($address));
    }
}

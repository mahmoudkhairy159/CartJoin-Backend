<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Modules\Notification\App\Contracts\CustomerMarketingConsentInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

final readonly class NotificationMarketingService
{
    public function __construct(
        private TenantContextInterface $context,
        private CustomerMarketingConsentInterface $consent,
    ) {}

    public function enabledFor(int $tenantId): bool
    {
        return (bool) config('notification.tenant_campaigns_enabled', false)
            && in_array($tenantId, (array) config('notification.tenant_campaign_ids', []), true);
    }

    public function isSuppressed(int $tenantId, string $email): bool
    {
        return DB::table('notification_email_suppressions')->where('tenant_id', $tenantId)
            ->where('email_hash', $this->fingerprint($tenantId, $email))->exists();
    }

    public function suppressHardBounce(int $tenantId, string $email): void
    {
        DB::table('notification_email_suppressions')->upsert([[
            'tenant_id' => $tenantId,
            'email_hash' => $this->fingerprint($tenantId, $email),
            'reason' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['tenant_id', 'email_hash'], ['reason', 'updated_at']);
    }

    public function unsubscribeUrl(int $tenantId, int $userId, string $email, string $locale = 'en'): string
    {
        return URL::temporarySignedRoute('notification.marketing.unsubscribe', now()->addMonths(6), [
            'tenant' => $tenantId, 'recipient' => $userId, 'fingerprint' => $this->fingerprint($tenantId, $email),
            'lang' => $locale === 'ar' ? 'ar' : 'en',
        ]);
    }

    public function unsubscribe(int $tenantId, int $userId, string $fingerprint): void
    {
        $tenant = Tenant::query()->findOrFail($tenantId);
        $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($tenantId, $userId, $fingerprint): void {
            DB::transaction(function () use ($tenantId, $userId, $fingerprint): void {
                $buyer = User::query()->lockForUpdate()->find($userId);
                abort_unless($buyer && $buyer->email && hash_equals($this->fingerprint($tenantId, $buyer->email), $fingerprint), 404);
                $this->consent->set($userId, 'offers', 'email', false);
            });
        });
    }

    private function fingerprint(int $tenantId, string $email): string
    {
        return hash_hmac('sha256', $tenantId.':'.mb_strtolower(trim($email)), (string) config('app.key'));
    }
}

<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Modules\Notification\App\Contracts\CustomerMarketingConsentInterface;
use Modules\Notification\App\Contracts\NotificationCampaignRepositoryInterface;
use Modules\Notification\App\Contracts\NotificationDeliveryRepositoryInterface;
use Modules\Notification\App\Contracts\NotificationMarketingServiceInterface;

final readonly class NotificationMarketingService implements NotificationMarketingServiceInterface
{
    public function __construct(
        private readonly NotificationDeliveryRepositoryInterface $deliveries,

        private readonly NotificationCampaignRepositoryInterface $campaigns,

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
        return $this->deliveries->emailSuppressed($tenantId, $this->fingerprint($tenantId, $email));
    }

    public function suppressHardBounce(int $tenantId, string $email): void
    {
        $this->deliveries->suppressEmail($tenantId, $this->fingerprint($tenantId, $email));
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
        $tenant = $this->campaigns->tenant($tenantId) ?? abort(404);
        $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($tenantId, $userId, $fingerprint): void {
            DB::transaction(function () use ($tenantId, $userId, $fingerprint): void {
                $buyer = $this->deliveries->lockBuyer($userId);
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

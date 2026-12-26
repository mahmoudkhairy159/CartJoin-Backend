<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services\Transports;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\MarketingTestTransportInterface;
use Modules\Notification\App\Contracts\NotificationRepositoryInterface;
use Modules\Notification\App\Enums\MarketingTestAcceptanceKind;

final class MarketingTestTransport implements MarketingTestTransportInterface
{
    public function __construct(private readonly NotificationRepositoryInterface $notifications) {}

    public function available(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('notification.marketing_test_enabled', false);
    }

    public function accept(int $tenantId, string $deliveryKey, string $phone, string $language): bool
    {
        if (! $this->available() || app(TenantContextInterface::class)->id() !== $tenantId
            || DB::transactionLevel() < 1 || PhoneNormalizer::normalizePhone($phone) === null) {
            return false;
        }
        try {
            $this->notifications->reserveTestAcceptance($tenantId, $deliveryKey, MarketingTestAcceptanceKind::CART_SMS_TEST, [
                'phone' => $phone,
                'language' => $language,
                'message' => $language === 'ar' ? 'يمكنك العودة إلى سلتك في هذا المتجر. راجع السعر والتوفر قبل الشراء.' : 'Your basket is still at this store. Check current price and availability before buying.',
            ]);
        } catch (\DomainException) {
            return false;
        }

        return true;
    }
}

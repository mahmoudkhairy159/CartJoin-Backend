<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services\Transports;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\MarketingTestTransportInterface;

final class MarketingTestTransport implements MarketingTestTransportInterface
{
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
        DB::table('marketing_test_acceptances')->insertOrIgnore(['tenant_id' => $tenantId, 'delivery_key' => $deliveryKey, 'channel' => 2,
            'encrypted_payload' => Crypt::encryptString(json_encode(['phone' => $phone, 'language' => $language,
                'message' => $language === 'ar' ? 'يمكنك العودة إلى سلتك في هذا المتجر. راجع السعر والتوفر قبل الشراء.' : 'Your basket is still at this store. Check current price and availability before buying.',
                'is_test' => true], JSON_THROW_ON_ERROR)), 'accepted_at' => now(), 'expires_at' => now()->addDay()]);

        return true;
    }
}

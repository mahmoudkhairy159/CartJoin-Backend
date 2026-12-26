<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\CustomerMarketingConsentInterface;
use Modules\Notification\App\Contracts\CustomerMarketingConsentRepositoryInterface;

final class CustomerMarketingConsentService implements CustomerMarketingConsentInterface
{
    public const PURPOSES = ['offers' => 1, 'cart_recovery' => 2, 'purchase_feedback' => 3];

    public const CHANNELS = ['email' => 1, 'sms' => 2, 'in_app' => 3];

    public const NOTICE_VERSION = '2026-11-19';

    public function __construct(private readonly CustomerMarketingConsentRepositoryInterface $consents, private readonly TenantContextInterface $context) {}

    public function preferences(int $userId): array
    {
        $tenantId = $this->tenantId();
        $rows = $this->consents->rows($tenantId, $userId);
        $preferences = [];
        foreach (self::PURPOSES as $purpose => $purposeId) {
            foreach (self::CHANNELS as $channel => $channelId) {
                if (! $this->supports($purpose, $channel)) {
                    continue;
                }
                $match = collect($rows)->first(fn ($row) => $row->purpose === $purposeId && $row->channel === $channelId);
                $preferences[] = ['purpose' => $purpose, 'channel' => $channel, 'granted' => $match !== null && $match->granted && $match->notice_version === self::NOTICE_VERSION, 'updated_at' => $match?->updated_at?->toIso8601String()];
            }
        }

        return ['tenant_id' => $tenantId, 'notice_version' => self::NOTICE_VERSION, 'preferences' => $preferences];
    }

    public function set(int $userId, string $purpose, string $channel, bool $granted): array
    {
        abort_unless($this->supports($purpose, $channel), 422);
        DB::transaction(fn () => $this->consents->record($this->tenantId(), $userId, self::PURPOSES[$purpose], self::CHANNELS[$channel], $granted, self::NOTICE_VERSION));

        return $this->preferences($userId);
    }

    public function allows(int $tenantId, int $userId, string $purpose, string $channel): bool
    {
        // This method is used by tenant-aware workers. Never broaden scope if
        // the caller's resolved workspace differs or is missing.
        return $this->context->id() === $tenantId && $this->supports($purpose, $channel)
            && $this->consents->allows($tenantId, $userId, self::PURPOSES[$purpose], self::CHANNELS[$channel], self::NOTICE_VERSION);
    }

    private function supports(string $purpose, string $channel): bool
    {
        return isset(self::PURPOSES[$purpose], self::CHANNELS[$channel])
            && ($channel !== 'in_app' || $purpose === 'purchase_feedback');
    }

    private function tenantId(): int
    {
        $id = $this->context->id();
        abort_unless($id !== null, 404);

        return (int) $id;
    }
}

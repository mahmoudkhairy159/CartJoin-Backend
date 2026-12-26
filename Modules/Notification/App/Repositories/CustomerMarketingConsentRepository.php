<?php

declare(strict_types=1);

namespace Modules\Notification\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Contracts\CustomerMarketingConsentRepositoryInterface;
use Modules\Notification\App\Models\CustomerMarketingConsent;

final class CustomerMarketingConsentRepository extends CustomBaseRepository implements CustomerMarketingConsentRepositoryInterface
{
    public function model(): string
    {
        return CustomerMarketingConsent::class;
    }

    public function rows(int $tenantId, int $userId): array
    {
        return CustomerMarketingConsent::query()->where('tenant_id', $tenantId)->where('user_id', $userId)->get()->all();
    }

    public function record(int $tenantId, int $userId, int $purpose, int $channel, bool $granted, string $version): void
    {
        // Serialize even the first opt-in; a row does not yet exist to lock.
        abort_unless(DB::table('users')->where('id', $userId)->whereNull('deleted_by_user_at')->where('is_active', 1)->where('blocked', 0)->where('is_guest', 0)->lockForUpdate()->first(['id']) !== null, 401);
        $row = CustomerMarketingConsent::query()->where('tenant_id', $tenantId)->where('user_id', $userId)->where('purpose', $purpose)->where('channel', $channel)->first();
        if ($row !== null && (bool) $row->granted === $granted && $row->notice_version === $version) {
            return;
        }
        $values = ['tenant_id' => $tenantId, 'user_id' => $userId, 'purpose' => $purpose, 'channel' => $channel, 'granted' => (int) $granted, 'notice_version' => $version];
        if ($row === null) {
            CustomerMarketingConsent::query()->create($values);
        } else {
            $row->fill($values)->save();
        }
        DB::table('customer_marketing_consent_events')->insert($values + ['created_at' => now()]);
    }

    public function allows(int $tenantId, int $userId, int $purpose, int $channel, string $version): bool
    {
        return CustomerMarketingConsent::query()->where('tenant_id', $tenantId)->where('user_id', $userId)->where('purpose', $purpose)->where('channel', $channel)->where('granted', 1)->where('notice_version', $version)
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('users')->whereColumn('users.id', 'customer_marketing_consents.user_id')->whereNull('users.deleted_by_user_at')->where('users.is_active', 1)->where('users.blocked', 0)->where('users.is_guest', 0))->exists();
    }
}

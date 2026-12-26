<?php

declare(strict_types=1);

namespace Modules\Notification\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Contracts\NotificationCampaignRepositoryInterface;
use Modules\Notification\App\Enums\NotificationCampaignStatus as Status;
use Modules\Notification\App\Enums\NotificationDeliveryStatus as DeliveryStatus;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationCampaign;
use Modules\Notification\App\Models\NotificationDelivery;
use Modules\Notification\App\Services\CustomerMarketingConsentService;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Enums\PreferredLanguageEnum;
use Modules\User\App\Models\User;

final class NotificationCampaignRepository extends CustomBaseRepository implements NotificationCampaignRepositoryInterface
{
    public function model(): string
    {
        return NotificationCampaign::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function scoped(?int $tenantId): Builder
    {
        return NotificationCampaign::query()->where('tenant_id', $tenantId);
    }

    public function snapshotAudience(NotificationCampaign $campaign, Builder $audience): void
    {
        DB::table('notification_campaign_audience')->insertUsing(
            ['campaign_id', 'recipient_id'],
            $audience->select([])->selectRaw('? as campaign_id', [$campaign->id])
                ->addSelect($audience->getModel()->getQualifiedKeyName())
                ->toBase(),
        );
    }

    /** @return list<int> */
    public function nextAudienceIds(NotificationCampaign $campaign, int $limit): array
    {
        return DB::table('notification_campaign_audience')->where('campaign_id', $campaign->id)
            ->where('recipient_id', '>', $campaign->audience_cursor)
            ->orderBy('recipient_id')->limit($limit)->pluck('recipient_id')
            ->map(static fn ($id): int => (int) $id)->all();
    }

    public function audience(NotificationCampaign $campaign, \DateTimeInterface $baseline): Builder
    {
        $query = $this->actorQuery($campaign);
        if ((int) $campaign->audience_mode === NotificationCampaign::SELECTED) {
            $query->whereKey($campaign->user_ids);
        }

        if ((int) $campaign->purpose !== NotificationCampaign::OFFERS) {
            return $query;
        }

        $query->whereNotNull('email_verified_at')->whereNotNull('email')
            ->whereExists(fn ($consent) => $consent->selectRaw('1')->from('customer_marketing_consents')
                ->whereColumn('customer_marketing_consents.user_id', 'users.id')
                ->where('tenant_id', $campaign->tenant_id)->where('purpose', CustomerMarketingConsentService::PURPOSES['offers'])
                ->where('channel', CustomerMarketingConsentService::CHANNELS['email'])->where('granted', 1)
                ->where('notice_version', CustomerMarketingConsentService::NOTICE_VERSION)
                ->where('updated_at', '<=', $baseline));
        $criteria = $campaign->segment ?? [];
        if (isset($criteria['language'])) {
            $query->where('preferable_language', PreferredLanguageEnum::fromLocaleCode($criteria['language'])->value);
        }
        if (isset($criteria['purchased_last_days'])) {
            $since = Carbon::instance($baseline)->subDays((int) $criteria['purchased_last_days']);
            $query->whereExists(fn ($orders) => $orders->selectRaw('1')->from('orders')->whereColumn('orders.user_id', 'users.id')
                ->where('orders.tenant_id', $campaign->tenant_id)->whereIn('orders.payment_status', [4, 7])
                ->where('orders.created_at', '>=', $since)
                ->where('orders.created_at', '<=', $baseline));
        }

        return $query;
    }

    public function actorQuery(NotificationCampaign $campaign): Builder
    {
        $class = NotificationUserType::getClass((int) $campaign->user_type);
        $query = $class::query()->where('is_active', 1)->where('blocked', 0);
        if ($class === User::class) {
            $query->where('is_guest', 0);
            if ($campaign->tenant_id !== null) {
                $query->whereHas('tenantCustomers', fn (Builder $membership) => $membership
                    ->where('tenant_customers.tenant_id', $campaign->tenant_id)->where('is_active', 1)->where('blocked', 0));
            }
        }

        return $query;
    }

    public function segmentQuery(?int $tenantId): \Illuminate\Database\Query\Builder
    {
        return DB::table('notification_audience_segments')->where('tenant_id', $tenantId);
    }

    public function eachDue(callable $kick): void
    {
        NotificationCampaign::query()->where('status', Status::SCHEDULED->value)->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')->orderBy('id')->limit(100)->pluck('id')
            ->each($kick);

        NotificationCampaign::query()->where('status', Status::PROCESSING->value)
            ->where(fn (Builder $work) => $work->whereNull('audience_completed_at')
                ->orWhereNotExists(fn ($deliveries) => $deliveries->selectRaw('1')->from('notification_deliveries')
                    ->whereColumn('notification_deliveries.campaign_id', 'notification_campaigns.id')
                    ->whereIn('notification_deliveries.status', DeliveryStatus::openValues())))
            ->orderBy('updated_at')->orderBy('id')->limit(100)->pluck('id')
            ->each($kick);
    }

    public function createCampaign(?int $tenantId, ?string $key, array $values): NotificationCampaign
    {
        $campaign = $key
            ? $this->scoped($tenantId)->lockForUpdate()->createOrFirst(['request_key' => $key], $values)
            : $this->scoped($tenantId)->create($values);
        if (! $campaign->exists) {
            throw new \RuntimeException('Notification campaign was not persisted.');
        }

        return $campaign;
    }

    public function updateCampaign(NotificationCampaign $campaign, array $values): void
    {
        if (! $campaign->update($values)) {
            throw new \RuntimeException('Notification campaign was not persisted.');
        }
    }

    public function deliveries(NotificationCampaign $campaign): Builder
    {
        return NotificationDelivery::query()->where('campaign_id', $campaign->id)
            ->where('tenant_id', $campaign->tenant_id);
    }

    public function findWork(int $id): ?NotificationCampaign
    {
        return NotificationCampaign::query()->find($id);
    }

    public function tenant(int $tenantId): ?Tenant
    {
        return Tenant::query()->find($tenantId);
    }

    public function sender(NotificationCampaign $campaign): ?Model
    {
        return $campaign->tenant_id === null
            ? Admin::query()->find($campaign->scheduled_by)
            : TenantAdmin::query()->where('tenant_id', $campaign->tenant_id)->eligible()->find($campaign->scheduled_by);
    }

    public function parentNotice(NotificationCampaign $campaign): Notification
    {
        return Notification::query()->where('tenant_id', $campaign->tenant_id)
            ->findOrFail($campaign->system_notification_id);
    }

    public function saveSegment(int $tenantId, int $creatorId, array $input): int
    {
        $key = ['tenant_id' => $tenantId, 'name' => $input['name']];
        $this->segmentQuery($tenantId)->upsert([$key + [
            'criteria' => json_encode($input['criteria'], JSON_THROW_ON_ERROR),
            'created_by' => $creatorId, 'created_at' => now(), 'updated_at' => now(),
        ]], ['tenant_id', 'name'], ['criteria', 'updated_at']);

        return (int) $this->segmentQuery($tenantId)->where('name', $input['name'])->value('id');
    }
}

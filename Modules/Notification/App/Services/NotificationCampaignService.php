<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Support\ApiPagination;
use DateTimeZone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Contracts\NotificationCampaignRepositoryInterface;
use Modules\Notification\App\Contracts\NotificationCampaignServiceInterface;
use Modules\Notification\App\Contracts\NotificationRepositoryInterface;
use Modules\Notification\App\Enums\NotificationCampaignStatus as Status;
use Modules\Notification\App\Enums\NotificationDeliveryStatus as DeliveryStatus;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\Notification\App\Jobs\AdvanceNotificationCampaign;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationCampaign as Campaign;
use Modules\Notification\App\Models\NotificationDelivery;
use Modules\Notification\App\Models\NotificationUser;
use Modules\Notification\App\Support\InboxAction;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Enums\PreferredLanguageEnum;
use Modules\User\App\Models\User;

final readonly class NotificationCampaignService implements NotificationCampaignServiceInterface
{
    private const AUDIENCE_BATCH_SIZE = 100;

    public function __construct(
        private NotificationCampaignRepositoryInterface $campaigns,
        private NotificationRepositoryInterface $notifications,
        private NotificationDeliveryService $delivery,
        private NotificationMarketingService $marketing,
        private NotificationCampaignAuthorization $authorization,
        private TenantContextInterface $context,
    ) {}

    public function create(Model $operator, array $input, ?string $requestKey, bool $immediate = false): Campaign
    {
        $tenantId = $this->tenantId($operator);
        $attributes = $this->attributes($operator, $tenantId, $input);
        if ($immediate) {
            $this->assertChannels(new Campaign($attributes), requireTransport: true);
        }
        $key = $requestKey ? hash('sha256', $operator::class.":{$operator->id}:{$tenantId}:{$requestKey}") : null;
        $hash = $key ? hash('sha256', json_encode([$attributes, $immediate], JSON_THROW_ON_ERROR)) : null;

        return DB::transaction(function () use ($attributes, $tenantId, $operator, $key, $hash, $immediate): Campaign {
            $values = $attributes + [
                'tenant_id' => $tenantId,
                'created_by' => $operator->id,
                'status' => $immediate ? Status::SCHEDULED : Status::DRAFT,
                'scheduled_at' => $immediate ? now() : null,
                'scheduled_by' => $immediate ? $operator->id : null,
                'legacy_immediate' => (int) $immediate,
                'request_hash' => $hash,
            ];
            $campaign = $key
                ? $this->campaigns->scoped($tenantId)->lockForUpdate()->createOrFirst(['request_key' => $key], $values)
                : $this->campaigns->scoped($tenantId)->create($values);
            abort_if($key && $campaign->request_hash !== $hash, 409, __('notification::campaign.request_conflict'));
            if ($immediate && $campaign->wasRecentlyCreated) {
                $this->kick((int) $campaign->id);
            }

            return $campaign;
        });
    }

    public function preview(Model $operator, array $input): array
    {
        $tenantId = $this->tenantId($operator);
        $campaign = new Campaign($this->attributes($operator, $tenantId, $input) + ['tenant_id' => $tenantId]);

        return [
            'estimated_recipients' => $this->audience($campaign, now())->count(),
            'channels' => $campaign->channels,
            'channel_availability' => $this->channelAvailability($campaign),
            'translations' => $campaign->copy,
            'action_url' => $campaign->data['url'] ?? null,
        ];
    }

    public function list(Model $operator, int $perPage): LengthAwarePaginator
    {
        return $this->campaigns->scoped($this->tenantId($operator))->latest('id')->paginate(ApiPagination::limit($perPage));
    }

    public function find(Model $operator, int $id): Campaign
    {
        return $this->campaigns->scoped($this->tenantId($operator))->findOrFail($id);
    }

    public function update(Model $operator, int $id, array $input): Campaign
    {
        $tenantId = $this->tenantId($operator);
        $attributes = $this->attributes($operator, $tenantId, $input);

        return DB::transaction(function () use ($tenantId, $id, $attributes): Campaign {
            $campaign = $this->campaigns->scoped($tenantId)->lockForUpdate()->findOrFail($id);
            abort_unless($campaign->status === Status::DRAFT, 409, __('notification::campaign.not_draft'));
            $campaign->update($attributes);

            return $campaign;
        });
    }

    public function schedule(Model $operator, int $id, ?Carbon $when): Campaign
    {
        return DB::transaction(function () use ($operator, $id, $when): Campaign {
            $campaign = $this->campaigns->scoped($this->tenantId($operator))->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($campaign->status, [Status::DRAFT, Status::SCHEDULED], true), 409, __('notification::campaign.already_started'));
            $this->authorizeAudience($operator, $campaign);
            $this->assertChannels($campaign, requireTransport: true);
            $campaign->update([
                'status' => Status::SCHEDULED,
                'scheduled_at' => $when?->utc() ?? now(),
                'scheduled_by' => $operator->id,
                'legacy_immediate' => 0,
            ]);
            if ($when === null) {
                $this->kick((int) $campaign->id);
            }

            return $campaign;
        });
    }

    public function cancel(Model $operator, int $id): Campaign
    {
        return DB::transaction(function () use ($operator, $id): Campaign {
            $campaign = $this->campaigns->scoped($this->tenantId($operator))->lockForUpdate()->findOrFail($id);
            if ($campaign->status !== Status::CANCELLED) {
                abort_unless(in_array($campaign->status, [Status::DRAFT, Status::SCHEDULED, Status::PROCESSING], true), 409, __('notification::campaign.already_finished'));
                $campaign->update([
                    'status' => Status::CANCELLED,
                    'cancelled_at' => now(),
                    'cancelled_by' => $operator->id,
                ]);
                $this->delivery->cancelCampaign((int) $campaign->id);
            }

            return $campaign;
        });
    }

    public function overview(Campaign $campaign): array
    {
        return NotificationDelivery::query()->where('campaign_id', $campaign->id)
            ->selectRaw('channel, status, COUNT(*) as total')->groupBy('channel', 'status')->get()
            ->groupBy(fn (NotificationDelivery $entry) => $entry->channel->label())->map(fn ($entries) => $entries->mapWithKeys(
                fn ($entry) => [$entry->status->label() => (int) $entry->total],
            )->all())->all();
    }

    /** @return array<string, bool> */
    public function channelAvailability(Campaign $campaign): array
    {
        $availability = [];
        foreach ($campaign->channels as $channel) {
            $availability[$channel] = $this->delivery->channelAvailable($channel);
        }

        return $availability;
    }

    public function scheduleTimezone(Campaign $campaign): string
    {
        $timezone = $campaign->tenant_id === null ? null
            : app(TenantSettingServiceInterface::class)->findByTenantId((int) $campaign->tenant_id)?->timezone;

        return in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) ? $timezone : 'UTC';
    }

    public function advanceDue(): void
    {
        Campaign::query()->where('status', Status::SCHEDULED->value)->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')->orderBy('id')->limit(100)->pluck('id')
            ->each(fn ($id) => $this->kick((int) $id));

        Campaign::query()->where('status', Status::PROCESSING->value)
            ->where(fn (Builder $work) => $work->whereNull('audience_completed_at')
                ->orWhereNotExists(fn ($deliveries) => $deliveries->selectRaw('1')->from('notification_deliveries')
                    ->whereColumn('notification_deliveries.campaign_id', 'notification_campaigns.id')
                    ->whereIn('notification_deliveries.status', DeliveryStatus::openValues())))
            ->orderBy('updated_at')->orderBy('id')->limit(100)->pluck('id')
            ->each(fn ($id) => $this->kick((int) $id));
    }

    public function advanceCampaign(int $id): void
    {
        $campaign = Campaign::query()->find($id);
        if (! $campaign || ! in_array($campaign->status, [Status::SCHEDULED, Status::PROCESSING], true)) {
            return;
        }

        if ($campaign->tenant_id === null) {
            $this->context->central(fn () => $this->advanceBatch($id, null));

            return;
        }

        $tenant = Tenant::query()->find($campaign->tenant_id);
        if (! $tenant || ! $tenant->is_active || ! $this->marketing->enabledFor((int) $tenant->id)) {
            $this->stopUnavailableCampaign($id, (int) $campaign->tenant_id);

            return;
        }

        $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK,
            fn () => $this->advanceBatch($id, (int) $tenant->id));
    }

    private function advanceBatch(int $id, ?int $tenantId): void
    {
        DB::transaction(function () use ($id, $tenantId): void {
            $campaign = $this->campaigns->scoped($tenantId)->lockForUpdate()->find($id);
            if (! $campaign || ! in_array($campaign->status, [Status::SCHEDULED, Status::PROCESSING], true)
                || $campaign->scheduled_at?->isFuture()) {
                return;
            }

            if (! $this->authorization->hasActiveSender($campaign)) {
                $campaign->update(['status' => Status::FAILED, 'completed_at' => now()]);
                $this->delivery->cancelCampaign((int) $campaign->id);

                return;
            }

            if ($campaign->audience_completed_at !== null) {
                $this->finish($campaign);

                return;
            }

            if ($campaign->status === Status::SCHEDULED) {
                $start = now();
                $this->campaigns->snapshotAudience($campaign, $this->audience($campaign, $start));
                $campaign->update([
                    'status' => Status::PROCESSING,
                    'started_at' => $start,
                    'audience_max_id' => null,
                ]);
            }

            // Older in-progress campaigns never captured the remaining audience.
            // Their existing delivery rows can settle without admitting any new recipients.
            $recipientIds = $campaign->audience_max_id === null
                ? $this->campaigns->nextAudienceIds($campaign, self::AUDIENCE_BATCH_SIZE)
                : [];
            if ($recipientIds === []) {
                $campaign->update(['audience_completed_at' => now()]);
                $this->finish($campaign);

                return;
            }

            $parent = $this->parent($campaign);
            $purpose = (int) $campaign->purpose === Campaign::OFFERS ? 'offers' : null;
            $recipientType = NotificationUserType::from((int) $campaign->user_type);
            $recipientClass = NotificationUserType::getClass($recipientType->value);
            foreach ($recipientIds as $recipientId) {
                foreach ($campaign->channels as $channel) {
                    $recipient = NotificationUser::create([
                        'system_notification_id' => $parent->id,
                        'user_id' => $recipientId,
                        'user_type' => $recipientClass,
                        'channel' => $channel,
                        'status' => 'pending',
                    ]);
                    $this->delivery->recordForRecipient(
                        $parent, $channel, $recipientType, $recipientId, (int) $recipient->id, $purpose,
                        'campaign:'.$id, $id,
                    );
                }
            }

            $campaign->update([
                'audience_cursor' => end($recipientIds),
                'recipient_count' => (int) $campaign->recipient_count + count($recipientIds),
                'audience_completed_at' => count($recipientIds) < self::AUDIENCE_BATCH_SIZE ? now() : null,
            ]);
            $parent->update(['recipients_count' => $campaign->recipient_count]);
        }, 3);
    }

    private function finish(Campaign $campaign): void
    {
        $deliveries = NotificationDelivery::query()->where('campaign_id', $campaign->id);
        if ((clone $deliveries)->whereIn('status', DeliveryStatus::openValues())->exists()) {
            return;
        }
        $accepted = (clone $deliveries)->whereIn('status', [DeliveryStatus::ACCEPTED->value, DeliveryStatus::PARTIAL->value])->count();
        $failed = (int) $campaign->audience_max_id > (int) $campaign->audience_cursor || (clone $deliveries)->whereIn('status', [
            DeliveryStatus::FAILED->value, DeliveryStatus::PARTIAL->value, DeliveryStatus::UNKNOWN->value,
        ])->exists();

        $campaign->update([
            'status' => $accepted > 0 ? ($failed ? Status::PARTIAL : Status::COMPLETED) : Status::FAILED,
            'completed_at' => now(),
        ]);
    }

    private function parent(Campaign $campaign): Notification
    {
        if ($campaign->system_notification_id !== null) {
            return Notification::query()->findOrFail($campaign->system_notification_id);
        }

        $parent = $this->notifications->create([
            'tenant_id' => $campaign->tenant_id,
            'user_type' => NotificationUserType::getClass((int) $campaign->user_type),
            'channel' => $campaign->channels[0],
            'type' => $campaign->notification_type,
            'data' => ($campaign->data ?? []) + [
                'purpose' => (int) $campaign->purpose === Campaign::OFFERS ? 'offers' : 'operational',
            ],
            'is_broadcast' => true,
            'status' => 'pending',
            'translations' => $campaign->copy,
        ]);
        $campaign->update(['system_notification_id' => $parent->id]);

        return $parent;
    }

    private function attributes(Model $operator, ?int $tenantId, array $input): array
    {
        $translations = $input['translations'] ?? [];
        if ($translations === []) {
            $translations[app()->getLocale() === 'ar' ? 'ar' : 'en'] = ['title' => $input['title'], 'message' => $input['message']];
        }
        ksort($translations);
        $channels = $input['channels'];
        sort($channels);
        $ids = array_map('intval', $input['user_ids'] ?? []);
        sort($ids);
        $criteria = isset($input['segment_id'])
            ? $this->segmentQuery($tenantId)->where('id', $input['segment_id'])->first()
            : null;
        abort_if($input['audience_mode'] === 'segment' && ! $criteria, 404);

        $attributes = [
            'purpose' => $input['purpose'] === 'offers' ? Campaign::OFFERS : Campaign::OPERATIONAL,
            'audience_mode' => match ($input['audience_mode']) {
                'all' => Campaign::ALL,
                'selected' => Campaign::SELECTED,
                'segment' => Campaign::SEGMENT,
            },
            'user_type' => (int) $input['user_type'],
            'user_ids' => $ids,
            'channels' => $channels,
            'segment' => $criteria ? json_decode($criteria->criteria, true, flags: JSON_THROW_ON_ERROR) : null,
            'notification_type' => $input['type'] ?? NotificationType::CUSTOM->value,
            'copy' => $translations,
            'data' => $input['data'] ?? [],
        ];
        $class = NotificationUserType::getClass($attributes['user_type']);
        $url = $attributes['data']['url'] ?? null;
        abort_if($url !== null && InboxAction::relativeUrl($url, $class) === null, 422, __('notification::campaign.invalid_action'));
        $campaign = new Campaign($attributes + ['tenant_id' => $tenantId]);
        $this->authorizeAudience($operator, $campaign);
        $this->assertChannels($campaign);
        if ((int) $campaign->audience_mode === Campaign::SELECTED) {
            $selected = $this->actorQuery($campaign)->whereKey($ids)->count();
            abort_unless($selected === count($ids), 404);
        }

        return $attributes;
    }

    private function authorizeAudience(Model $operator, Campaign $campaign): void
    {
        if ($operator instanceof Admin) {
            abort_unless((int) $campaign->purpose === Campaign::OPERATIONAL && (int) $campaign->audience_mode !== Campaign::SEGMENT, 422,
                __('notification::campaign.operational_only'));
            if ((int) $campaign->audience_mode === Campaign::ALL) {
                abort_unless($operator->hasPermission('notifications.broadcast-all'), 403);
                abort_unless(in_array($campaign->notification_type, [
                    NotificationType::SYSTEM_ANNOUNCEMENT->value, NotificationType::SYSTEM_UPDATE->value, NotificationType::NEW_POLICY_UPDATE->value,
                ], true), 422, __('notification::campaign.operational_type'));
            }

            return;
        }

        abort_unless((int) $campaign->user_type === NotificationUserType::CUSTOMER->value
            && (int) $campaign->purpose === Campaign::OFFERS, 422, __('notification::campaign.tenant_offers_only'));
        abort_unless(isset($campaign->copy['en'], $campaign->copy['ar']), 422, __('notification::campaign.bilingual_required'));
    }

    private function assertChannels(Campaign $campaign, bool $requireTransport = false): void
    {
        $allowed = (int) $campaign->purpose === Campaign::OFFERS ? ['email'] : ['database'];
        abort_unless(array_diff($campaign->channels, $allowed) === [], 422, __('notification::campaign.unsupported_channel'));
        if ($requireTransport) {
            abort_if(in_array(false, $this->channelAvailability($campaign), true), 422, __('notification::campaign.unavailable_channel'));
        }
    }

    private function stopUnavailableCampaign(int $id, int $tenantId): void
    {
        DB::transaction(function () use ($id, $tenantId): void {
            $campaign = $this->campaigns->scoped($tenantId)->lockForUpdate()->find($id);
            if ($campaign && in_array($campaign->status, [Status::SCHEDULED, Status::PROCESSING], true)) {
                $campaign->update(['status' => Status::FAILED, 'completed_at' => now()]);
                $this->delivery->cancelCampaign($id);
            }
        });
    }

    private function actorQuery(Campaign $campaign): Builder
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

    private function audience(Campaign $campaign, \DateTimeInterface $baseline): Builder
    {
        $query = $this->actorQuery($campaign);
        if ((int) $campaign->audience_mode === Campaign::SELECTED) {
            $query->whereKey($campaign->user_ids);
        }

        if ((int) $campaign->purpose !== Campaign::OFFERS) {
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

    public function segments(Model $operator): array
    {
        $tenantId = $this->tenantId($operator);
        abort_if($tenantId === null, 404);

        return $this->segmentQuery($tenantId)->orderBy('name')->limit(100)->get()->map(fn ($segment) => [
            'id' => (int) $segment->id, 'name' => $segment->name, 'criteria' => json_decode($segment->criteria, true, flags: JSON_THROW_ON_ERROR),
        ])->all();
    }

    public function saveSegment(Model $operator, array $input): array
    {
        $tenantId = $this->tenantId($operator);
        abort_if($tenantId === null, 404);
        $key = ['tenant_id' => $tenantId, 'name' => $input['name']];
        $this->segmentQuery($tenantId)->upsert([$key + [
            'criteria' => json_encode($input['criteria'], JSON_THROW_ON_ERROR),
            'created_by' => $operator->id, 'created_at' => now(), 'updated_at' => now(),
        ]], ['tenant_id', 'name'], ['criteria', 'updated_at']);

        return ['id' => (int) $this->segmentQuery($tenantId)->where('name', $input['name'])->value('id')] + $input;
    }

    private function segmentQuery(?int $tenantId): \Illuminate\Database\Query\Builder
    {
        return DB::table('notification_audience_segments')->where('tenant_id', $tenantId);
    }

    private function tenantId(Model $operator): ?int
    {
        if ($operator instanceof Admin) {
            abort_if($this->context->id() !== null, 404);

            return null;
        }

        $tenantId = $this->context->id();
        abort_unless($operator instanceof TenantAdmin && $tenantId !== null && (int) $operator->tenant_id === $tenantId
            && $this->marketing->enabledFor($tenantId), 404);

        return $tenantId;
    }

    private function kick(int $id): void
    {
        DB::afterCommit(static function () use ($id): void {
            try {
                AdvanceNotificationCampaign::dispatch($id);
            } catch (\Throwable $failure) {
                report(new \RuntimeException('Notification campaign queue handoff failed: '.$failure::class));
            }
        });
    }
}

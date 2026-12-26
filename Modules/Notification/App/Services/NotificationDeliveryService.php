<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Notification\App\Contracts\CustomerMarketingConsentInterface;
use Modules\Notification\App\Contracts\NotificationDeliveryRepositoryInterface;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;
use Modules\Notification\App\Contracts\SmsTransportInterface;
use Modules\Notification\App\Enums\NotificationCampaignStatus;
use Modules\Notification\App\Enums\NotificationDeliveryChannel as Channel;
use Modules\Notification\App\Enums\NotificationDeliveryStatus as Status;
use Modules\Notification\App\Enums\NotificationUserType as Recipient;
use Modules\Notification\App\Jobs\SendNotificationJob;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationCampaign;
use Modules\Notification\App\Models\NotificationDelivery;
use Modules\Notification\App\Models\NotificationPushEndpoint;
use Modules\Notification\App\Models\NotificationSubscription;
use Modules\Notification\App\Models\NotificationUser;
use Modules\Notification\App\Services\Drivers\EmailDriver;
use Modules\Notification\App\Services\Drivers\FcmDriver;
use Modules\Notification\App\Support\InboxAction;
use Modules\Storefront\App\Support\DiscoveryOrigin;
use Modules\Tenant\App\Contracts\TenantDomainServiceInterface;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Throwable;

final class NotificationDeliveryService
{
    private const MAX_ATTEMPTS = 4;

    public function __construct(
        private readonly NotificationDeliveryRepositoryInterface $deliveries,
        private readonly NotificationPushEndpointRepositoryInterface $endpoints,
        private readonly TenantContextInterface $context,
        private readonly CustomerMarketingConsentInterface $consent,
    ) {}

    public function record(
        Notification $notification,
        string $channel,
        Model $recipient,
        ?int $notificationUserId = null,
        ?string $purpose = null,
        ?string $sourceKey = null,
        ?int $campaignId = null,
    ): NotificationDelivery {
        $type = Recipient::fromClass($recipient::class) ?? throw new \InvalidArgumentException('Unsupported notification recipient');
        $recipientId = $recipient->getKey() ?? throw new \InvalidArgumentException('Missing notification recipient ID');

        return $this->recordForRecipient($notification, $channel, $type, (int) $recipientId,
            $notificationUserId, $purpose, $sourceKey, $campaignId);
    }

    public function recordForRecipient(
        Notification $notification,
        string $channel,
        Recipient $type,
        int $recipientId,
        ?int $notificationUserId,
        ?string $purpose,
        ?string $sourceKey,
        ?int $campaignId,
    ): NotificationDelivery {
        $channel = Channel::named($channel) ?? throw new \InvalidArgumentException('Unsupported notification channel');
        $key = hash('sha256', json_encode([
            $notification->tenant_id, $type->value, $recipientId, $channel->value,
            $campaignId, $purpose, $sourceKey ?? "notification:{$notification->id}",
        ], JSON_THROW_ON_ERROR));

        $delivery = $this->deliveries->record($key, [
            'tenant_id' => $notification->tenant_id,
            'system_notification_id' => $notification->id,
            'system_notification_user_id' => $notificationUserId,
            'campaign_id' => $campaignId,
            'recipient_id' => $recipientId,
            'recipient_type' => $type,
            'channel' => $channel,
            'purpose' => $purpose,
            'status' => Status::PENDING,
            'available_at' => now(),
            'expires_at' => now()->addDays((int) config('notification.delivery_ttl_days', 1)),
        ]);

        if ($delivery->wasRecentlyCreated) {
            DB::afterCommit(fn () => $this->enqueue($delivery->id));
        }

        return $delivery;
    }

    public function channelAvailable(string $channel): bool
    {
        return match (Channel::named($channel)) {
            Channel::DATABASE => true,
            Channel::EMAIL => (bool) config('notification.live_email_enabled') && $this->mailTransportIsExternal(),
            Channel::FCM => (bool) config('notification.live_push_enabled'),
            Channel::SMS => app(SmsTransportInterface::class)->isTest(),
            default => false,
        };
    }

    private function mailTransportIsExternal(): bool
    {
        $default = config('mail.default');
        $transport = config("mail.mailers.{$default}.transport");

        // Composite transports can silently fall back to a log/array mailer.
        return is_string($transport) && ! in_array($transport, ['log', 'array', 'failover', 'roundrobin'], true);
    }

    public function deliver(int $id): void
    {
        $delivery = $this->claim($id);
        if ($delivery === null) {
            return;
        }

        if ($delivery->tenant_id === null) {
            $this->context->central(fn () => $this->send($delivery));

            return;
        }

        $surface = Surface::BACKGROUND_WORK;
        try {
            $tenant = $this->context->resolve($delivery->tenant_id, $surface);
        } catch (TenantNotResolvable) {
            $this->complete($delivery, Status::SUPPRESSED, 'store_unavailable');

            return;
        }

        $this->context->run($tenant, $surface, Origin::UNIT_OF_WORK, fn () => $this->send($delivery));
    }

    public function reconcile(): void
    {
        $this->deliveries->stale()->select(['id'])->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                DB::transaction(function () use ($row): void {
                    $delivery = $this->deliveries->lock($row->id);
                    if ($delivery?->status !== Status::PROCESSING || $delivery->claimed_at?->gt(now()->subMinutes(5))) {
                        return;
                    }
                    $this->deliveries->expireInFlightAttempts($delivery->id);
                    $outcomes = $this->deliveries->lastAttemptOutcomes($delivery->id);
                    $unsent = $outcomes->contains(fn ($attempt) => in_array((int) $attempt->status, [Status::PENDING->value, Status::RETRY->value], true));
                    if (! $unsent && $outcomes->contains('status', Status::UNKNOWN->value)) {
                        $this->project($delivery, Status::UNKNOWN, 'worker_interrupted');

                        return;
                    }
                    if ($outcomes->isNotEmpty() && ! $unsent) {
                        $accepted = $outcomes->contains('status', Status::ACCEPTED->value);
                        $acceptedTest = $outcomes->contains('status', Status::ACCEPTED_TEST->value);
                        $status = match (true) {
                            $acceptedTest => Status::ACCEPTED_TEST,
                            $accepted && $outcomes->every(fn ($attempt) => (int) $attempt->status === Status::ACCEPTED->value) => Status::ACCEPTED,
                            $accepted => Status::PARTIAL,
                            default => Status::FAILED,
                        };
                        $this->project($delivery, $status, 'worker_interrupted_after_send');

                        return;
                    }
                    if ($delivery->attempt_count >= self::MAX_ATTEMPTS) {
                        $hasAccepted = $outcomes->contains('status', Status::ACCEPTED->value);
                        $status = $hasAccepted ? Status::PARTIAL : Status::FAILED;
                        $this->project($delivery, $status, 'worker_retries_exhausted');

                        return;
                    }
                    $this->project($delivery, Status::RETRY, 'worker_interrupted_before_send', now());
                }, 3);
            }
        });

        $this->deliveries->due()->orderBy('id')->limit(500)->pluck('id')->each(fn ($id) => $this->enqueue((int) $id));
    }

    public function retryNotification(int $notificationId): int
    {
        return DB::transaction(function () use ($notificationId): int {
            $rows = $this->deliveries->byNotification($notificationId)
                ->whereNull('campaign_id')
                ->where('status', Status::FAILED->value)
                ->where('reason', 'retry_exhausted')
                ->where('attempt_count', '<', self::MAX_ATTEMPTS + 1)
                ->where('expires_at', '>', now())
                ->lockForUpdate()->get();

            foreach ($rows as $delivery) {
                $this->project($delivery, Status::RETRY, 'operator_retry', now());
                DB::afterCommit(fn () => $this->enqueue($delivery->id));
            }

            return $rows->count();
        }, 3);
    }

    public function cancelCampaign(int $campaignId): int
    {
        return DB::transaction(function () use ($campaignId): int {
            $cancelled = $this->deliveries->byCampaign($campaignId)
                ->whereIn('status', [Status::PENDING->value, Status::RETRY->value])
                ->update(['status' => Status::CANCELLED->value, 'reason' => 'campaign_cancelled', 'claimed_at' => null]);
            if ($cancelled === 0) {
                return 0;
            }

            $rows = $this->deliveries->byCampaign($campaignId)->where('status', Status::CANCELLED->value);
            foreach ((clone $rows)->distinct()->pluck('system_notification_id') as $id) {
                $notification = Notification::query()->lockForUpdate()->find($id);
                if ($notification) {
                    $pivots = (clone $rows)->where('system_notification_id', $id)->select('system_notification_user_id');
                    NotificationUser::query()->where('system_notification_id', $id)->whereIn('id', $pivots)
                        ->update(['status' => 'failed', 'sent_at' => null]);
                    $this->projectBroadcast($notification);
                }
            }

            return $cancelled;
        }, 3);
    }

    private function enqueue(int $id): void
    {
        try {
            SendNotificationJob::dispatch($id);
        } catch (Throwable $error) {
            Log::warning('Notification delivery could not be queued', ['delivery_id' => $id, 'exception_type' => $error::class]);
        }
    }

    private function claim(int $id): ?NotificationDelivery
    {
        return DB::transaction(function () use ($id): ?NotificationDelivery {
            $delivery = $this->deliveries->lock($id);
            if (! $delivery || ! in_array($delivery->status, [Status::PENDING, Status::RETRY], true)
                || $delivery->available_at->isFuture()) {
                return null;
            }
            if ($delivery->expires_at->isPast()) {
                $this->project($delivery, Status::FAILED, 'delivery_expired');

                return null;
            }
            if (! $this->campaignActive($delivery)) {
                $this->project($delivery, Status::CANCELLED, 'campaign_cancelled');

                return null;
            }
            if (! $this->channelAvailable($delivery->channel->label())) {
                $this->project($delivery, Status::SUPPRESSED, 'channel_unavailable');

                return null;
            }
            if ($delivery->channel === Channel::FCM && $delivery->system_notification_user_id !== null) {
                $inboxStatus = $this->pairedInbox($delivery)->value('status');
                if ($inboxStatus === 'pending') {
                    $delivery->update(['available_at' => now()->addSeconds(10)]);

                    return null;
                }
                if ($inboxStatus !== null && $inboxStatus !== 'sent') {
                    $this->project($delivery, Status::SUPPRESSED, 'inbox_unavailable');

                    return null;
                }
            }
            $channel = $delivery->channel->label();
            $limit = (int) config("notification.rate_limits.{$channel}", 100);
            $delay = max(1, (int) config("notification.rate_limit_decay.{$channel}", 1)) * 60;
            $limitKey = "notification_delivery:{$channel}";
            if (! RateLimiter::attempt($limitKey, $limit, fn () => true, $delay)) {
                $delivery->update(['available_at' => now()->addSeconds(max(1, RateLimiter::availableIn($limitKey)))]);

                return null;
            }

            $delivery->update([
                'status' => Status::PROCESSING,
                'claimed_at' => now(),
                'attempt_count' => min(250, $delivery->attempt_count + 1),
                'reason' => null,
            ]);

            return $delivery;
        }, 3);
    }

    private function send(NotificationDelivery $delivery): void
    {
        $notification = Notification::query()->with('translations')->find($delivery->system_notification_id);
        $actor = $this->recipient($delivery);
        $reason = $this->suppression($delivery, $notification, $actor);
        if ($reason !== null) {
            $this->complete($delivery, Status::SUPPRESSED, $reason);

            return;
        }

        if ($delivery->channel === Channel::DATABASE) {
            DB::transaction(function () use ($delivery): void {
                if ($this->campaignActive($delivery, lock: true)) {
                    $this->complete($delivery, Status::ACCEPTED);
                } else {
                    $this->complete($delivery, Status::CANCELLED, 'campaign_cancelled');
                }
            }, 3);

            return;
        }

        $copy = $this->copy($notification, $actor);
        if ($copy === null) {
            $this->complete($delivery, Status::FAILED, 'missing_template_copy');

            return;
        }

        $targets = $delivery->channel === Channel::FCM ? $this->preparePushTargets($delivery, $actor) : collect([null]);
        foreach ($targets as $endpoint) {
            $this->sendToTarget($delivery, $notification, $copy, $endpoint);
        }
        $this->finish($delivery);
    }

    private function preparePushTargets(NotificationDelivery $delivery, Model $actor): Collection
    {
        $targets = $this->endpoints->active($actor);
        $keys = $targets->map(fn (NotificationPushEndpoint $endpoint) => $this->destinationKey($endpoint->token_hash))->all();

        return DB::transaction(function () use ($delivery, $targets, $keys): Collection {
            if (! $this->holdsClaim($delivery)) {
                return collect();
            }
            if ($this->deliveries->lastAttemptOutcomes($delivery->id)->isEmpty()) {
                $this->deliveries->reserveDestinations($delivery->id, $keys);
            }
            $this->deliveries->suppressUnavailableDestinations($delivery->id, $keys);

            return $targets;
        }, 3);
    }

    private function sendToTarget(
        NotificationDelivery $delivery,
        Notification $notification,
        array $copy,
        ?NotificationPushEndpoint $endpoint,
    ): void {
        $started = DB::transaction(function () use ($delivery, $notification, $endpoint): ?array {
            if (! $this->campaignActive($delivery, lock: true) || ! $this->holdsClaim($delivery)
                || ! Notification::query()->whereKey($notification->id)->exists()) {
                return null;
            }
            if ($delivery->purpose === 'offers' && $delivery->channel === Channel::EMAIL) {
                User::query()->whereKey($delivery->recipient_id)->lockForUpdate()->first();
            }
            $actor = $this->recipient($delivery);
            if ($this->suppression($delivery, $notification, $actor) !== null) {
                return null;
            }

            $freshEndpoint = $endpoint ? $this->endpoints->active($actor, $endpoint->id)->first() : null;
            $destination = match ($delivery->channel) {
                Channel::FCM => $freshEndpoint?->token,
                Channel::EMAIL => $actor->email,
                Channel::SMS => $actor->phone,
                default => null,
            };
            if (! is_string($destination) || trim($destination) === ''
                || ($delivery->channel === Channel::EMAIL && filter_var($destination, FILTER_VALIDATE_EMAIL) === false)) {
                return null;
            }

            $key = $this->destinationKey($freshEndpoint?->token_hash ?? $destination);
            $outcomes = $this->deliveries->lastAttemptOutcomes($delivery->id);
            $prior = $outcomes->get($key);
            if ($prior && ! in_array((int) $prior->status, [Status::PENDING->value, Status::RETRY->value], true)) {
                return null;
            }
            if ($prior === null && $outcomes->isNotEmpty()) {
                // A retry applies to the original failed destination only.
                return null;
            }
            if ($this->frequencyLimited($delivery)) {
                return null;
            }

            return [$this->deliveries->startAttempt($delivery, $key), $actor, $destination, $freshEndpoint];
        }, 3);

        if ($started === null) {
            return;
        }

        [$attempt, $actor, $destination, $freshEndpoint] = $started;
        [$status, $reason, $reference] = $freshEndpoint
            ? ($this->endpoints->withLockedEndpoint($actor, $freshEndpoint, function (NotificationPushEndpoint $current) use ($delivery, $notification, $actor, $copy): array {
                $outcome = $this->sendToProvider($delivery, $notification, $actor, $current->token, $copy);
                if ($outcome[0] === Status::ACCEPTED || $outcome[1] === 'unregistered_device') {
                    $this->endpoints->recordOutcome($actor, $current, $outcome[0] === Status::ACCEPTED);
                }

                return $outcome;
            }) ?? [Status::SUPPRESSED, 'device_ownership_changed', null])
            : $this->sendToProvider($delivery, $notification, $actor, $destination, $copy);
        if ($reason === 'mailbox_does_not_exist' && $delivery->purpose === 'offers' && $delivery->tenant_id !== null) {
            app(NotificationMarketingService::class)->suppressHardBounce($delivery->tenant_id, $destination);
        }
        $this->deliveries->finishAttempt($attempt, $status, $reason, $reference);
    }

    private function holdsClaim(NotificationDelivery $delivery): bool
    {
        $current = $this->deliveries->lock($delivery->id);

        return $current?->status === Status::PROCESSING
            && $current->attempt_count === $delivery->attempt_count
            && $current->claimed_at?->isAfter(now()->subMinutes(5));
    }

    private function destinationKey(string $value): string
    {
        return hash_hmac('sha256', trim($value), (string) config('app.key'));
    }

    private function sendToProvider(
        NotificationDelivery $delivery,
        Notification $notification,
        Model $actor,
        #[\SensitiveParameter] string $destination,
        array $copy,
    ): array {
        try {
            $channel = $delivery->channel->label();
            $driver = app(config("notification.drivers.{$channel}"));
            if ($driver instanceof FcmDriver) {
                return $driver->deliver($destination, $copy['title'], $copy['message'], $this->pushData($delivery, $notification));
            }
            if ($driver instanceof EmailDriver) {
                return $driver->deliver($destination, $copy['title'], $copy['message'], $this->emailData($delivery, $notification, $actor));
            }
            $sent = $driver->send($destination, $copy['title'], $copy['message'], $this->emailData($delivery, $notification, $actor));
            $accepted = $delivery->channel === Channel::SMS ? Status::ACCEPTED_TEST : Status::ACCEPTED;

            return $sent ? [$accepted, null, null] : [Status::FAILED, 'transport_rejected', null];
        } catch (Throwable $error) {
            // A provider connection can break after the provider accepted the message.
            Log::warning('Notification provider outcome unknown', ['delivery_id' => $delivery->id, 'exception_type' => $error::class]);

            return [Status::UNKNOWN, 'provider_outcome_unknown', null];
        }
    }

    private function recipient(NotificationDelivery $delivery): ?Model
    {
        $class = Recipient::getClass($delivery->recipient_type->value);
        $actor = $class::query()->where('is_active', 1)->where('blocked', 0)->find($delivery->recipient_id);
        if (! $actor || $actor->deleted_by_user_at !== null || ($actor instanceof User && $actor->is_guest)) {
            return null;
        }

        $tenant = $delivery->tenant_id;
        if ($tenant === null) {
            return $actor;
        }

        $eligible = match ($delivery->recipient_type) {
            Recipient::CUSTOMER => $actor->tenantCustomers()->where('tenant_id', $tenant)
                ->where('is_active', 1)->where('blocked', 0)->exists(),
            Recipient::TENANT_ADMIN => (int) $actor->tenant_id === $tenant,
            Recipient::VENDOR_ADMIN => DB::table('tenant_vendors')->where('tenant_id', $tenant)
                ->where('vendor_id', $actor->vendor_id)->where('status', TenantVendorStatus::APPROVED->value)
                ->whereExists(fn ($vendor) => $vendor->selectRaw('1')->from('vendors')
                    ->whereColumn('vendors.id', 'tenant_vendors.vendor_id')->where('vendors.is_active', 1))->exists(),
            Recipient::ADMIN => true,
        };

        return $eligible ? $actor : null;
    }

    private function suppression(NotificationDelivery $delivery, ?Notification $notification, ?Model $actor): ?string
    {
        if (! $notification || ! $actor || (int) $notification->tenant_id !== (int) $delivery->tenant_id) {
            return 'recipient_or_notification_unavailable';
        }
        if ($notification->type === 'webhook_disabled'
            && $delivery->recipient_type === Recipient::TENANT_ADMIN && ! $actor->hasPermission('webhooks.show')) {
            return 'recipient_permission_revoked';
        }
        $channel = $delivery->channel->label();
        if ($notification->topic_id !== null && ! NotificationSubscription::query()
            ->where('topic_id', $notification->topic_id)->where('subscriber_type', $actor::class)
            ->where('subscriber_id', $actor->getKey())->where('is_active', 1)
            ->whereHas('topic', fn ($topic) => $topic->where('is_active', 1))
            ->get()->contains(fn ($subscription) => $subscription->channels === null
                || in_array($channel, $subscription->channels, true))) {
            return 'topic_subscription_withdrawn';
        }
        if ($delivery->purpose !== null) {
            $preferenceChannel = $delivery->channel === Channel::DATABASE ? 'in_app' : $channel;
            if (! $actor instanceof User || $delivery->tenant_id === null
                || ! $this->consent->allows($delivery->tenant_id, $delivery->recipient_id, $delivery->purpose, $preferenceChannel)) {
                return 'consent_unavailable';
            }
        }
        if ($delivery->channel === Channel::EMAIL && $actor instanceof User && $actor->email_verified_at === null) {
            return 'verified_email_required';
        }
        if ($delivery->purpose === 'offers' && $delivery->channel === Channel::EMAIL) {
            $marketing = app(NotificationMarketingService::class);
            if (! $marketing->enabledFor($delivery->tenant_id)) {
                return 'marketing_disabled';
            }
            if (is_string($actor->email) && $marketing->isSuppressed($delivery->tenant_id, $actor->email)) {
                return 'address_suppressed';
            }
        }

        return null;
    }

    private function frequencyLimited(NotificationDelivery $delivery): bool
    {
        if ($delivery->purpose !== 'offers' || $delivery->channel !== Channel::EMAIL) {
            return false;
        }

        return NotificationDelivery::query()->where('tenant_id', $delivery->tenant_id)
            ->where('recipient_type', Recipient::CUSTOMER->value)->where('recipient_id', $delivery->recipient_id)
            ->where('channel', Channel::EMAIL->value)->where('purpose', 'offers')->whereKeyNot($delivery->id)
            ->whereExists(fn ($attempts) => $attempts->selectRaw('1')->from('notification_delivery_attempts')
                ->whereColumn('notification_delivery_attempts.notification_delivery_id', 'notification_deliveries.id')
                ->whereIn('notification_delivery_attempts.status', [Status::PROCESSING->value, Status::ACCEPTED->value, Status::UNKNOWN->value])
                ->where('notification_delivery_attempts.started_at', '>', now()->subDay()))
            ->exists();
    }

    private function campaignActive(NotificationDelivery $delivery, bool $lock = false): bool
    {
        if ($delivery->campaign_id === null) {
            return true;
        }

        $campaign = NotificationCampaign::query()->whereKey($delivery->campaign_id)
            ->where('tenant_id', $delivery->tenant_id);
        if ($lock) {
            $campaign->lockForUpdate();
        }

        $campaign = $campaign->first();

        return $campaign?->status === NotificationCampaignStatus::PROCESSING
            && app(NotificationCampaignAuthorization::class)->hasActiveSender($campaign);
    }

    private function copy(Notification $notification, Model $actor): ?array
    {
        $locale = $actor->preferable_language ?: config('app.fallback_locale', 'en');
        $translation = $notification->translate($locale, true) ?? $notification->translations->first();
        $title = $translation?->title ?? $notification->title;
        $message = $translation?->message ?? $notification->message;

        return filled($title) && filled($message) ? ['title' => $title, 'message' => $message] : null;
    }

    private function pushData(NotificationDelivery $delivery, Notification $notification): array
    {
        $inbox = $this->pairedInbox($delivery)->where('status', 'sent')->exists();
        $data = $inbox ? ['notification_id' => (string) $notification->id] : [];
        $url = InboxAction::relativeUrl($notification->data['url'] ?? null, Recipient::getClass($delivery->recipient_type->value));
        if ($url !== null) {
            $data['action_url'] = $url;
        }
        if ($delivery->tenant_id !== null) {
            $data['store_id'] = (string) $delivery->tenant_id;
        }

        return $data;
    }

    private function pairedInbox(NotificationDelivery $delivery): Builder
    {
        return NotificationUser::query()->where('system_notification_id', $delivery->system_notification_id)
            ->where('user_id', $delivery->recipient_id)
            ->where('user_type', Recipient::getClass($delivery->recipient_type->value))
            ->where('channel', 'database');
    }

    private function emailData(NotificationDelivery $delivery, Notification $notification, Model $actor): array
    {
        if ($delivery->channel !== Channel::EMAIL) {
            return [];
        }

        $data = ['locale' => $actor->preferable_language === 'ar' ? 'ar' : 'en'];
        if ($delivery->tenant_id !== null) {
            $origin = app(TenantDomainServiceInterface::class)->canonicalUrl($delivery->tenant_id);
            $path = InboxAction::relativeUrl($notification->data['url'] ?? null, $actor::class);
            if (is_string($origin) && DiscoveryOrigin::allows($origin) && $path !== null) {
                $data['action_url'] = rtrim($origin, '/').$path;
            }
            if ($delivery->purpose === 'offers') {
                $data['list_unsubscribe'] = app(NotificationMarketingService::class)
                    ->unsubscribeUrl($delivery->tenant_id, $delivery->recipient_id, $actor->email, $data['locale']);
            }
        }

        return $data;
    }

    private function finish(NotificationDelivery $delivery): void
    {
        $attempts = $this->deliveries->lastAttemptOutcomes($delivery->id);
        $hasAccepted = $attempts->contains('status', Status::ACCEPTED->value);
        $hasRetry = $attempts->contains(fn ($attempt) => in_array((int) $attempt->status, [Status::PENDING->value, Status::RETRY->value], true));
        if (! $this->campaignActive($delivery)) {
            $status = match (true) {
                $hasAccepted && $attempts->every(fn ($attempt) => (int) $attempt->status === Status::ACCEPTED->value) => Status::ACCEPTED,
                $hasAccepted => Status::PARTIAL,
                $attempts->contains('status', Status::UNKNOWN->value) => Status::UNKNOWN,
                default => Status::CANCELLED,
            };
            $this->complete($delivery, $status, 'campaign_cancelled');

            return;
        }
        if ($hasRetry && $delivery->attempt_count < self::MAX_ATTEMPTS) {
            $this->complete($delivery, Status::RETRY, 'provider_retry', now()->addSeconds(60 * (2 ** $delivery->attempt_count)));

            return;
        }
        $status = match (true) {
            $attempts->isEmpty() => Status::SUPPRESSED,
            $attempts->every(fn ($attempt) => (int) $attempt->status === Status::ACCEPTED->value) => Status::ACCEPTED,
            $attempts->every(fn ($attempt) => (int) $attempt->status === Status::ACCEPTED_TEST->value) => Status::ACCEPTED_TEST,
            $attempts->every(fn ($attempt) => (int) $attempt->status === Status::SUPPRESSED->value) => Status::SUPPRESSED,
            $hasAccepted => Status::PARTIAL,
            $attempts->contains('status', Status::UNKNOWN->value) => Status::UNKNOWN,
            default => Status::FAILED,
        };
        $reason = match (true) {
            $attempts->isEmpty() => $this->frequencyLimited($delivery) ? 'frequency_limit' : 'no_eligible_destination',
            $hasRetry => 'retry_exhausted',
            $status === Status::UNKNOWN => 'provider_outcome_unknown',
            $status === Status::PARTIAL => 'some_destinations_failed',
            $status === Status::FAILED => $attempts->first()->reason ?? 'provider_rejected',
            default => null,
        };
        $this->complete($delivery, $status, $reason);
    }

    private function complete(NotificationDelivery $delivery, Status $status, ?string $reason = null, ?\DateTimeInterface $availableAt = null): void
    {
        DB::transaction(function () use ($delivery, $status, $reason, $availableAt): void {
            $current = $this->deliveries->lock($delivery->id);
            if ($current?->status === Status::PROCESSING && $current->attempt_count === $delivery->attempt_count) {
                $this->project($current, $status, $reason, $availableAt);
            }
        }, 3);
    }

    private function project(NotificationDelivery $delivery, Status $status, ?string $reason = null, ?\DateTimeInterface $availableAt = null): void
    {
        $accepted = in_array($status, [Status::ACCEPTED, Status::PARTIAL, Status::ACCEPTED_TEST], true);
        $delivery->update([
            'status' => $status,
            'reason' => $reason,
            'available_at' => $availableAt ?? $delivery->available_at,
            'claimed_at' => null,
            'accepted_at' => $accepted ? now() : null,
        ]);
        $legacyStatus = $accepted ? 'sent' : (in_array($status->value, Status::openValues(), true) ? 'pending' : 'failed');
        $legacy = ['status' => $legacyStatus, 'sent_at' => $accepted ? now() : null];
        $notification = Notification::query()->lockForUpdate()->find($delivery->system_notification_id);
        if (! $notification) {
            return;
        }
        if ($delivery->system_notification_user_id === null) {
            $notification->update($legacy);

            return;
        }

        $pivot = NotificationUser::query()->where('system_notification_id', $notification->id)->whereKey($delivery->system_notification_user_id);
        $pivot->update($legacy);
        $this->projectBroadcast($notification);
    }

    private function projectBroadcast(Notification $notification): void
    {
        $statuses = $notification->users()->select('status')->distinct()->pluck('status');
        $parentStatus = match (true) {
            $statuses->contains('pending') => 'pending',
            $statuses->contains('sent') => 'sent',
            default => 'failed',
        };
        $notification->update(['status' => $parentStatus, 'sent_at' => $parentStatus === 'sent' ? ($notification->sent_at ?? now()) : null]);
    }
}

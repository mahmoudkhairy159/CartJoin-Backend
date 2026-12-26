<?php

declare(strict_types=1);

namespace Modules\Notification\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\NotificationDeliveryRepositoryInterface;
use Modules\Notification\App\Enums\NotificationDeliveryChannel as Channel;
use Modules\Notification\App\Enums\NotificationDeliveryStatus as Status;
use Modules\Notification\App\Enums\NotificationUserType as Recipient;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationCampaign;
use Modules\Notification\App\Models\NotificationDelivery;
use Modules\Notification\App\Models\NotificationSubscription;
use Modules\Notification\App\Models\NotificationUser;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Prettus\Repository\Eloquent\BaseRepository;

final class NotificationDeliveryRepository extends BaseRepository implements NotificationDeliveryRepositoryInterface
{
    public function model(): string
    {
        return NotificationDelivery::class;
    }

    public function record(string $key, array $attributes): NotificationDelivery
    {
        $delivery = NotificationDelivery::query()->firstOrCreate(['work_key' => $key], $attributes);
        if (! $delivery->exists) {
            throw new \RuntimeException('Notification delivery was not persisted.');
        }

        return $delivery;
    }

    public function lock(int $id): ?NotificationDelivery
    {
        return NotificationDelivery::query()->lockForUpdate()->find($id);
    }

    public function due(): Builder
    {
        return NotificationDelivery::query()
            ->whereIn('status', [Status::PENDING->value, Status::RETRY->value])
            ->where('available_at', '<=', now());
    }

    public function stale(): Builder
    {
        return NotificationDelivery::query()->where('status', Status::PROCESSING->value)
            ->where('claimed_at', '<=', now()->subMinutes(5));
    }

    public function byNotification(int $notificationId): Builder
    {
        return NotificationDelivery::query()->where('system_notification_id', $notificationId);
    }

    public function byCampaign(int $campaignId): Builder
    {
        return NotificationDelivery::query()->where('campaign_id', $campaignId)
            ->whereExists(fn ($campaign) => $campaign->selectRaw('1')->from('notification_campaigns as c')
                ->where('c.id', $campaignId)->whereColumn('c.system_notification_id', 'notification_deliveries.system_notification_id')
                ->where(fn ($tenant) => $tenant->whereColumn('c.tenant_id', 'notification_deliveries.tenant_id')
                    ->orWhere(fn ($platform) => $platform->whereNull('c.tenant_id')->whereNull('notification_deliveries.tenant_id'))));
    }

    public function startAttempt(NotificationDelivery $delivery, string $destinationKey): int
    {
        return DB::table('notification_delivery_attempts')->insertGetId([
            'notification_delivery_id' => $delivery->id,
            'attempt_number' => $delivery->attempt_count,
            'destination_key' => $destinationKey,
            'status' => Status::PROCESSING->value,
            'started_at' => now(),
        ]);
    }

    public function reserveDestinations(int $deliveryId, array $destinationKeys): void
    {
        $time = now();
        $rows = array_map(fn (string $key): array => [
            'notification_delivery_id' => $deliveryId,
            'attempt_number' => 0,
            'destination_key' => $key,
            'status' => Status::PENDING->value,
            'started_at' => $time,
        ], $destinationKeys);
        if ($rows !== []) {
            DB::table('notification_delivery_attempts')->insertOrIgnore($rows);
        }
    }

    public function suppressUnavailableDestinations(int $deliveryId, array $eligibleKeys): void
    {
        $outcomes = $this->lastAttemptOutcomes($deliveryId);
        $ids = $outcomes->filter(fn ($attempt) => in_array((int) $attempt->status, [Status::PENDING->value, Status::RETRY->value], true)
            && ! in_array($attempt->destination_key, $eligibleKeys, true))->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('notification_delivery_attempts')->whereIn('id', $ids)->update([
                'status' => Status::SUPPRESSED->value, 'reason' => 'destination_no_longer_eligible', 'finished_at' => now(),
            ]);
        }
    }

    public function finishAttempt(int $attemptId, Status $status, ?string $reason = null, ?string $reference = null): void
    {
        DB::table('notification_delivery_attempts')->where('id', $attemptId)
            ->where('status', Status::PROCESSING->value)->update([
                'status' => $status->value, 'reason' => $reason, 'provider_reference' => $reference, 'finished_at' => now(),
            ]);
    }

    public function expireInFlightAttempts(int $deliveryId): void
    {
        DB::table('notification_delivery_attempts')->where('notification_delivery_id', $deliveryId)
            ->where('status', Status::PROCESSING->value)->update([
                'status' => Status::UNKNOWN->value, 'reason' => 'worker_interrupted', 'finished_at' => now(),
            ]);
    }

    public function lastAttemptOutcomes(int $deliveryId): Collection
    {
        $latest = DB::table('notification_delivery_attempts')->where('notification_delivery_id', $deliveryId)
            ->selectRaw('MAX(id) as id')->groupBy('destination_key');

        return DB::table('notification_delivery_attempts')->whereIn('id', $latest)->get()->keyBy('destination_key');
    }

    public function summary(int $notificationId): Collection
    {
        $statuses = Status::openValues();
        $slots = implode(', ', array_fill(0, count($statuses), '?'));

        return $this->byNotification($notificationId)->selectRaw('channel, status, COUNT(*) AS total')
            ->selectRaw("SUM(CASE WHEN status IN ($slots) AND available_at < ? THEN 1 ELSE 0 END) AS overdue",
                [...$statuses, now()->subMinutes(5)])->groupBy('channel', 'status')->get();
    }

    public function updateDelivery(NotificationDelivery $delivery, array $values): void
    {
        if (! $delivery->update($values)) {
            throw new \RuntimeException('Notification delivery was not persisted.');
        }
    }

    public function suppressEmail(int $tenantId, string $hash): void
    {
        DB::table('notification_email_suppressions')->upsert([[
            'tenant_id' => $tenantId,
            'email_hash' => $hash,
            'reason' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['tenant_id', 'email_hash'], ['reason', 'updated_at']);
    }

    public function recipient(NotificationDelivery $delivery): ?Model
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

    public function pairedInbox(NotificationDelivery $delivery): Builder
    {
        return NotificationUser::query()->where('system_notification_id', $delivery->system_notification_id)
            ->where('user_id', $delivery->recipient_id)
            ->where('user_type', Recipient::getClass($delivery->recipient_type->value))
            ->where('channel', 'database');
    }

    public function frequencyLimited(NotificationDelivery $delivery): bool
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

    public function campaign(NotificationDelivery $delivery, bool $lock): ?NotificationCampaign
    {
        $campaign = NotificationCampaign::query()->whereKey($delivery->campaign_id)
            ->where('system_notification_id', $delivery->system_notification_id)
            ->where('tenant_id', $delivery->tenant_id);
        if ($lock) {
            $campaign->lockForUpdate();
        }

        return $campaign->first();

    }

    public function subscribed(int $topicId, Model $actor, string $channel): bool
    {
        return NotificationSubscription::query()
            ->where('topic_id', $topicId)->where('subscriber_type', $actor::class)
            ->where('subscriber_id', $actor->getKey())->where('is_active', 1)
            ->whereHas('topic', fn ($topic) => $topic->where('is_active', 1))
            ->get()->contains(fn ($subscription) => $subscription->channels === null
                || in_array($channel, $subscription->channels, true));
    }

    public function lockBuyer(int $id): ?User
    {
        return User::query()->lockForUpdate()->find($id);
    }

    public function emailSuppressed(int $tenantId, string $hash): bool
    {
        return DB::table('notification_email_suppressions')->where('tenant_id', $tenantId)
            ->where('email_hash', $hash)->exists();
    }

    public function notice(NotificationDelivery $delivery): Builder
    {
        return Notification::query()->whereKey($delivery->system_notification_id)
            ->where('tenant_id', $delivery->tenant_id);
    }

    private function recipients(int $noticeId): Builder
    {
        return NotificationUser::query()->where('system_notification_id', $noticeId);
    }

    public function lockCampaignNotice(int $campaignId, int $noticeId): ?Notification
    {
        return Notification::query()->whereKey($noticeId)->whereExists(fn ($campaign) => $campaign
            ->selectRaw('1')->from('notification_campaigns as c')->where('c.id', $campaignId)
            ->whereColumn('c.system_notification_id', 'system_notifications.id')
            ->where(fn ($tenant) => $tenant->whereColumn('c.tenant_id', 'system_notifications.tenant_id')
                ->orWhere(fn ($platform) => $platform->whereNull('c.tenant_id')->whereNull('system_notifications.tenant_id'))))
            ->lockForUpdate()->first();
    }

    public function cancelPending(int $campaignId): int
    {
        return $this->byCampaign($campaignId)
            ->whereIn('status', [Status::PENDING->value, Status::RETRY->value])
            ->update(['status' => Status::CANCELLED->value, 'reason' => 'campaign_cancelled', 'claimed_at' => null]);
    }

    public function failCancelledRecipients(Builder $rows, int $id): void
    {
        $pivots = (clone $rows)->where('system_notification_id', $id)->select('system_notification_user_id');
        $this->recipients((int) $id)->whereIn('id', $pivots)
            ->update(['status' => 'failed', 'sent_at' => null]);
    }

    public function projectRecipient(NotificationDelivery $delivery, array $legacy): void
    {
        $pivot = $this->recipients((int) $delivery->system_notification_id)->whereKey($delivery->system_notification_user_id)
            ->where('user_id', $delivery->recipient_id)->where('user_type', Recipient::getClass($delivery->recipient_type->value))
            ->where('channel', $delivery->channel->label());
        $pivot->update($legacy);
    }

    public function recipientStatuses(Notification $notification): Collection
    {
        return $notification->users()->select('status')->distinct()->pluck('status');
    }
}

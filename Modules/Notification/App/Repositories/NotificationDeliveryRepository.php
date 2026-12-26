<?php

declare(strict_types=1);

namespace Modules\Notification\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Contracts\NotificationDeliveryRepositoryInterface;
use Modules\Notification\App\Enums\NotificationDeliveryStatus as Status;
use Modules\Notification\App\Models\NotificationDelivery;
use Prettus\Repository\Eloquent\BaseRepository;

final class NotificationDeliveryRepository extends BaseRepository implements NotificationDeliveryRepositoryInterface
{
    public function model(): string
    {
        return NotificationDelivery::class;
    }

    public function record(string $key, array $attributes): NotificationDelivery
    {
        return NotificationDelivery::query()->firstOrCreate(['work_key' => $key], $attributes);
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
        return NotificationDelivery::query()->where('campaign_id', $campaignId);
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
}

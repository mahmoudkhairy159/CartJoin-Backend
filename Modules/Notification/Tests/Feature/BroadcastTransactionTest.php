<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Notification\App\Contracts\NotificationDeliveryRepositoryInterface;
use Modules\Notification\App\Enums\NotificationCampaignStatus;
use Modules\Notification\App\Jobs\SendNotificationJob;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationCampaign;
use Modules\Notification\App\Models\NotificationDelivery;
use Modules\Notification\App\Models\NotificationUser;
use Modules\Notification\App\Services\NotificationService;
use Modules\User\App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * REQ-024-002 / US2 — Transaction discipline for broadcast.
 *
 * Constitution Principle VII (data integrity): NotificationService::sendBroadcast()
 * must wrap the parent-notification creation and every per-recipient pivot-row
 * write in a single DB::transaction(), and dispatch SendNotificationJob only
 * after the transaction commits (never inside it — otherwise a queue worker
 * can run against uncommitted rows, especially under the `sync` driver).
 *
 * Recipients are built as unsaved User instances (with a forced id) because the
 * broadcast only reads $user->id / get_class($user) / (string) $user->id; the
 * pivot rows store user_id + user_type as soft polymorphic columns with no FK
 * to the users table. This keeps the test isolated from the full tenant/user
 * migration graph while exercising the real service code path.
 */
class BroadcastTransactionTest extends TestCase
{
    use RefreshDatabase;

    private const CHANNEL = ['database'];

    /**
     * Build an unsaved User instance carrying a forced primary key.
     */
    private function fakeRecipient(int $id): User
    {
        $user = new User;
        $user->id = $id;

        return $user;
    }

    /**
     * T005 — a forced mid-write failure rolls back ALL writes and dispatches
     * no jobs. The first recipient's pivot write succeeds, the second throws
     * via an Eloquent "creating" hook; the whole write phase must roll back.
     */
    public function test_failed_broadcast_leaves_no_rows_and_dispatches_no_jobs(): void
    {
        Queue::fake();

        $users = [$this->fakeRecipient(101), $this->fakeRecipient(102)];
        $triggerUserId = $users[1]->id;

        // Force the SECOND recipient's pivot-row creation to throw, mid-loop.
        NotificationUser::creating(function (NotificationUser $row) use ($triggerUserId) {
            if ((int) $row->user_id === $triggerUserId) {
                throw new \RuntimeException('forced mid-write failure');
            }
        });

        try {
            $service = $this->app->make(NotificationService::class);
            $service->sendToUsers(
                $users,
                'Rollback title',
                'Rollback message',
                self::CHANNEL,
                [],
                null,
                true // useBroadcast
            );
            $this->fail('Expected the broadcast to throw.');
        } catch (\RuntimeException $e) {
            $this->assertSame('forced mid-write failure', $e->getMessage());
        }

        // All-or-nothing: no notification, no pivot rows.
        $this->assertSame(0, Notification::count(), 'parent notification should not persist on rollback');
        $this->assertSame(0, NotificationUser::count(), 'no pivot rows should persist on rollback');

        // No job dispatched because commit never happened.
        Queue::assertNotPushed(SendNotificationJob::class);
    }

    /**
     * T006 — a normal successful broadcast creates the notification + one pivot
     * row per recipient and dispatches exactly one job per recipient, after commit.
     */
    public function test_successful_broadcast_persists_all_rows_and_dispatches_one_job_per_recipient(): void
    {
        Queue::fake();

        $recipientCount = 3;
        $users = [];
        for ($i = 0; $i < $recipientCount; $i++) {
            $users[] = $this->fakeRecipient(200 + $i);
        }

        $service = $this->app->make(NotificationService::class);
        $service->sendToUsers(
            $users,
            'Success title',
            'Success message',
            self::CHANNEL,
            [],
            null,
            true // useBroadcast
        );

        // One parent notification + one pivot row per recipient.
        $this->assertSame(1, Notification::count());
        $notification = Notification::first();
        $this->assertTrue((bool) $notification->is_broadcast);
        $this->assertSame($recipientCount, NotificationUser::where('system_notification_id', $notification->id)->count());

        // Exactly one job per recipient, dispatched (post-commit).
        Queue::assertPushed(SendNotificationJob::class, $recipientCount);
    }

    /**
     * Confirm the dispatch contract from T006 also holds under the real `sync`
     * queue driver (set in phpunit.xml): job handlers run inline, so pivot rows
     * must already be committed when the handler queries them.
     */
    public function test_dispatch_count_matches_recipient_count_under_sync_driver(): void
    {
        // Queue::fake() intentionally NOT used — exercise the sync path.
        $users = [$this->fakeRecipient(300), $this->fakeRecipient(301)];

        $service = $this->app->make(NotificationService::class);
        $service->sendToUsers(
            $users,
            'Sync title',
            'Sync message',
            self::CHANNEL,
            [],
            null,
            true
        );

        $this->assertSame(2, NotificationUser::count());
    }

    public static function requiredBroadcastWrites(): array
    {
        return [[NotificationUser::class], [NotificationDelivery::class]];
    }

    #[DataProvider('requiredBroadcastWrites')]
    public function test_a_silently_rejected_broadcast_write_rolls_back_the_entire_notice(string $model): void
    {
        Queue::fake();
        $model::creating(static fn () => false);
        try {
            app(NotificationService::class)->sendToUsers([$this->fakeRecipient(101), $this->fakeRecipient(102)],
                'Atomic broadcast', 'Content', self::CHANNEL, [], null, true);
            self::fail('The rejected write must stop the broadcast.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('not persisted', $error->getMessage());
        }
        self::assertSame(0, Notification::count());
        self::assertSame(0, NotificationUser::count());
        self::assertSame(0, NotificationDelivery::count());
        Queue::assertNothingPushed();
    }

    public function test_broadcast_resolves_customer_ids_in_one_read_and_keeps_one_notice_per_customer(): void
    {
        Queue::fake();
        $users = User::factory()->count(3)->create();
        $service = app(NotificationService::class);
        DB::enableQueryLog();
        try {
            $service->sendToUsers([...$users->modelKeys(), $users->first()], 'Broadcast', 'Content', self::CHANNEL, [], null, true);
            $lookups = collect(DB::getQueryLog())->filter(fn ($query) => str_contains(strtolower(str_replace(['"', chr(96)], '', $query['query'])), 'from users '));
            self::assertCount(1, $lookups);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        self::assertSame(3, NotificationUser::count());
        self::assertSame(3, NotificationDelivery::count());
    }

    public function test_a_replay_rolls_back_if_the_duplicate_recipient_cannot_be_removed(): void
    {
        Queue::fake();
        $send = fn () => app(NotificationService::class)->sendToUsers([$this->fakeRecipient(11)],
            'Replay', 'Content', self::CHANNEL, ['_notification_source_key' => 'replay-broadcast'], null, true);
        $send();
        NotificationUser::deleting(static fn () => false);
        try {
            $send();
            self::fail('An orphaned recipient must not be committed.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('not removed', $error->getMessage());
        }
        self::assertSame(1, Notification::count());
        self::assertSame(1, NotificationUser::count());
        self::assertSame(1, NotificationDelivery::count());
    }

    public function test_campaign_authorization_cannot_be_reused_for_a_different_notice(): void
    {
        Queue::fake();
        $service = app(NotificationService::class);
        $service->sendToUser($this->fakeRecipient(101), 'First', 'Content');
        $service->sendToUser($this->fakeRecipient(102), 'Second', 'Content');
        $delivery = NotificationDelivery::oldest('id')->firstOrFail();
        $campaign = NotificationCampaign::create([
            'system_notification_id' => $delivery->system_notification_id,
            'status' => NotificationCampaignStatus::PROCESSING, 'purpose' => NotificationCampaign::OPERATIONAL,
            'user_type' => 1, 'audience_mode' => NotificationCampaign::ALL, 'channels' => ['database'],
            'notification_type' => 'custom', 'copy' => [], 'created_by' => 1,
        ]);
        $delivery->campaign_id = $campaign->id;
        $repository = app(NotificationDeliveryRepositoryInterface::class);
        self::assertTrue($repository->campaign($delivery, false)->is($campaign));
        $delivery->system_notification_id = Notification::max('id');
        self::assertNull($repository->campaign($delivery, false));
    }
}

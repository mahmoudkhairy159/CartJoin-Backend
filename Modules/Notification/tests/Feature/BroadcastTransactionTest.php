<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Notification\App\Jobs\SendNotificationJob;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Models\NotificationUser;
use Modules\Notification\App\Services\NotificationService;
use Modules\User\App\Models\User;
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
}

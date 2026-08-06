<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Notification\App\Models\Notification;
use Tests\TestCase;

/**
 * REQ-024-003 / US3 — Statistics endpoint efficiency (optional, LOW).
 *
 * The Admin statistics() endpoint previously issued six independent COUNT()
 * queries. This audit consolidates them into one aggregate query while
 * preserving the exact response payload (keys, values, order) and status code.
 *
 * These tests prove:
 *   1. The endpoint issues exactly ONE query against system_notifications.
 *   2. The payload keys/values match the seeded fixture counts.
 */
class NotificationStatisticsQueryCountTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // A role with permission_type=all grants notifications.show, isolating
        // the query-count concern from authorization.
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);

        $this->admin = Admin::create([
            'name' => 'Stats Admin',
            'username' => 'stats_admin',
            'email' => 'stats@example.test',
            'phone' => '1000000002',
            'password' => 'secret',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    public function test_statistics_endpoint_issues_one_aggregate_query(): void
    {
        // Seed a known mix.
        $this->seedNotifications(2);

        $notificationQueryCount = 0;
        DB::listen(function ($query) use (&$notificationQueryCount) {
            if (str_contains($query->sql, 'system_notifications')) {
                $notificationQueryCount++;
            }
        });

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/notifications/statistics/overview');

        $response->assertOk();

        $this->assertSame(
            1,
            $notificationQueryCount,
            "Expected exactly 1 query against system_notifications, got {$notificationQueryCount}."
        );
    }

    public function test_statistics_payload_matches_seeded_counts(): void
    {
        // 5 sent (2 of them read), 3 pending, 2 failed.
        $this->seedNotifications(2);

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/notifications/statistics/overview');

        $response->assertOk();
        $response->assertJsonPath('success', true);

        // 10 total: 5 sent, 3 pending, 2 failed; 2 read, 8 unread.
        $response->assertJsonPath('data.total', 10);
        $response->assertJsonPath('data.sent', 5);
        $response->assertJsonPath('data.pending', 3);
        $response->assertJsonPath('data.failed', 2);
        $response->assertJsonPath('data.read', 2);
        $response->assertJsonPath('data.unread', 8);
    }

    public function test_statistics_payload_is_zero_valued_when_empty(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/notifications/statistics/overview');

        $response->assertOk();
        $response->assertJsonPath('data.total', 0);
        $response->assertJsonPath('data.sent', 0);
        $response->assertJsonPath('data.pending', 0);
        $response->assertJsonPath('data.failed', 0);
        $response->assertJsonPath('data.read', 0);
        $response->assertJsonPath('data.unread', 0);
    }

    /**
     * Seed 10 notifications: 5 sent (2 of them read), 3 pending, 2 failed.
     * The $sentReadCount param controls how many of the 5 sent rows are marked read.
     */
    private function seedNotifications(int $sentReadCount = 2): void
    {
        $sentReadCount = max(0, min(5, $sentReadCount));

        for ($i = 0; $i < 5; $i++) {
            Notification::create([
                'user_id' => 1,
                'user_type' => 'Modules\\User\\App\\Models\\User',
                'channel' => 'database',
                'type' => 'custom',
                'status' => 'sent',
                'read_at' => $i < $sentReadCount ? now() : null,
                'title' => 'sent-'.$i,
                'message' => 'm',
            ]);
        }

        for ($i = 0; $i < 3; $i++) {
            Notification::create([
                'user_id' => 1,
                'user_type' => 'Modules\\User\\App\\Models\\User',
                'channel' => 'database',
                'type' => 'custom',
                'status' => 'pending',
                'title' => 'pending-'.$i,
                'message' => 'm',
            ]);
        }

        for ($i = 0; $i < 2; $i++) {
            Notification::create([
                'user_id' => 1,
                'user_type' => 'Modules\\User\\App\\Models\\User',
                'channel' => 'database',
                'type' => 'custom',
                'status' => 'failed',
                'title' => 'failed-'.$i,
                'message' => 'm',
            ]);
        }
    }
}

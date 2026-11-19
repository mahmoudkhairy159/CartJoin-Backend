<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class ReviewReminderSchemaTest extends TestCase
{
    use RefreshDatabase { beginDatabaseTransaction as private beginOriginalDatabaseTransaction; }

    private const SOURCE_COLUMNS = ['source_version', 'baseline_kind', 'baseline_at', 'recipient_user_id',
        'contact_fingerprint', 'consent_notice_version', 'deadline_at'];

    private const ORIGINAL_COLUMNS = ['id', 'tenant_id', 'order_id', 'due_at', 'available_at', 'sent_at',
        'skipped_at', 'attempts', 'last_error_class', 'created_at', 'updated_at'];

    private Tenant $tenant;

    private User $buyer;

    private Currency $currency;

    private Order $order;

    public function beginDatabaseTransaction(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA foreign_keys = ON');
        $this->beginOriginalDatabaseTransaction();
        $this->beforeApplicationDestroyed(fn () => $pdo->exec('PRAGMA foreign_keys = OFF'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        $this->freezeTime();
        $this->tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $this->buyer = User::factory()->create(['tenant_id' => null]);
        $this->currency = Currency::factory()->create();
        $this->order = $this->orderFor($this->tenant);
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    public function test_upgrade_preserves_existing_request_values_and_never_invents_source_or_acceptance(): void
    {
        $migration = $this->migration();
        $migration->down();
        try {
            $requestId = $this->request($this->tenant, $this->order, [
                'sent_at' => now()->subDays(2), 'attempts' => 3,
                'last_error_class' => 'HistoricalNotificationFailure',
            ]);
            $before = $this->originalRequest($requestId);
            $migration->up();
            self::assertSame($before, $this->originalRequest($requestId));
            $row = DB::table('review_delivery_requests')->where('id', $requestId)->first();
            foreach (self::SOURCE_COLUMNS as $column) {
                self::assertNull($row->{$column}, 'A migration must not invent '.$column);
            }
            self::assertDatabaseCount('review_reminder_work', 0);
            self::assertDatabaseCount('review_reminder_attempts', 0);
        } finally {
            if (! Schema::hasColumn('review_delivery_requests', 'source_version')) {
                $migration->up();
            }
        }
    }

    public function test_same_tenant_request_work_and_attempt_references_are_accepted(): void
    {
        $requestId = $this->request($this->tenant, $this->order);
        $workId = $this->work((int) $this->tenant->id, $requestId, 1);
        DB::table('review_reminder_attempts')->insert($this->attempt((int) $this->tenant->id, $requestId, $workId));
        self::assertDatabaseHas('review_reminder_attempts', ['tenant_id' => $this->tenant->id,
            'request_id' => $requestId, 'work_id' => $workId]);
    }

    public function test_work_cannot_reference_another_tenants_request(): void
    {
        $requestId = $this->request($this->tenant, $this->order);
        $other = Tenant::factory()->create();
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY constraint failed');
        $this->work((int) $other->id, $requestId, 1);
    }

    public function test_attempt_cannot_relabel_its_parent_request_and_work_as_another_tenant(): void
    {
        $requestId = $this->request($this->tenant, $this->order);
        $workId = $this->work((int) $this->tenant->id, $requestId, 1);
        $other = Tenant::factory()->create();
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY constraint failed');
        DB::table('review_reminder_attempts')->insert($this->attempt((int) $other->id, $requestId, $workId));
    }

    public function test_attempt_cannot_combine_its_valid_request_with_another_tenants_work(): void
    {
        $requestId = $this->request($this->tenant, $this->order);
        $workId = $this->work((int) $this->tenant->id, $requestId, 1);
        $other = Tenant::factory()->create();
        $otherRequestId = $this->request($other, $this->orderFor($other));
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY constraint failed');
        DB::table('review_reminder_attempts')->insert($this->attempt((int) $other->id, $otherRequestId, $workId));
    }

    public function test_attempt_cannot_combine_two_different_requests_in_the_same_tenant(): void
    {
        $firstRequestId = $this->request($this->tenant, $this->order);
        $secondRequestId = $this->request($this->tenant, $this->orderFor($this->tenant));
        $workId = $this->work((int) $this->tenant->id, $firstRequestId, 1);
        // Both tenant/request and tenant/work exist: only the full three-column
        // parent identity prevents incorrectly attributing this attempt.
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY constraint failed');
        DB::table('review_reminder_attempts')->insert($this->attempt((int) $this->tenant->id, $secondRequestId, $workId));
    }

    public function test_channels_are_independent_but_each_request_channel_is_unique(): void
    {
        $requestId = $this->request($this->tenant, $this->order);
        $this->work((int) $this->tenant->id, $requestId, 1);
        $this->work((int) $this->tenant->id, $requestId, 2);
        self::assertDatabaseCount('review_reminder_work', 2);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('UNIQUE constraint failed');
        $this->work((int) $this->tenant->id, $requestId, 1);
    }

    public function test_down_and_up_preserve_original_requests_and_purchase_records(): void
    {
        $requestId = $this->request($this->tenant, $this->order, ['skipped_at' => now()->subDay(), 'attempts' => 2,
            'source_version' => 1, 'baseline_kind' => 3, 'baseline_at' => now()->subDays(4),
            'recipient_user_id' => $this->buyer->id, 'contact_fingerprint' => str_repeat('a', 64),
            'consent_notice_version' => 'schema-fixture', 'deadline_at' => now()->addDays(10)]);
        $workId = $this->work((int) $this->tenant->id, $requestId, 2);
        DB::table('review_reminder_attempts')->insert($this->attempt((int) $this->tenant->id, $requestId, $workId));
        $before = $this->originalRequest($requestId);
        $orderBefore = (array) DB::table('orders')->where('id', $this->order->id)->first();
        $migration = $this->migration();
        try {
            $migration->down();
            self::assertFalse(Schema::hasTable('review_reminder_attempts'));
            self::assertFalse(Schema::hasTable('review_reminder_work'));
            self::assertFalse(Schema::hasColumn('review_delivery_requests', 'source_version'));
            self::assertSame($before, $this->originalRequest($requestId));
            self::assertSame($orderBefore, (array) DB::table('orders')->where('id', $this->order->id)->first());
        } finally {
            if (! Schema::hasColumn('review_delivery_requests', 'source_version')) {
                $migration->up();
            }
        }
        self::assertSame($before, $this->originalRequest($requestId));
        foreach (self::SOURCE_COLUMNS as $column) {
            self::assertNull(DB::table('review_delivery_requests')->where('id', $requestId)->value($column));
        }
        $newWorkId = $this->work((int) $this->tenant->id, $requestId, 1);
        DB::table('review_reminder_attempts')->insert($this->attempt((int) $this->tenant->id, $requestId, $newWorkId));
        self::assertDatabaseCount('review_reminder_attempts', 1);
    }

    private function migration(): Migration
    {
        return require module_path('Review', 'Database/migrations/2026_11_19_050000_create_review_reminder_operations.php');
    }

    private function orderFor(Tenant $tenant): Order
    {
        return $tenant->run(fn () => Order::factory()->create(['tenant_id' => $tenant->id,
            'user_id' => $this->buyer->id, 'currency_id' => $this->currency->id]));
    }

    private function request(Tenant $tenant, Order $order, array $overrides = []): int
    {
        return DB::table('review_delivery_requests')->insertGetId(array_replace([
            'tenant_id' => $tenant->id, 'order_id' => $order->id, 'due_at' => now()->subDay(),
            'available_at' => now()->subHours(12), 'sent_at' => null, 'skipped_at' => null,
            'attempts' => 0, 'last_error_class' => null, 'created_at' => now()->subDays(4), 'updated_at' => now()->subDay(),
        ], $overrides));
    }

    private function work(int $tenantId, int $requestId, int $channel): int
    {
        return DB::table('review_reminder_work')->insertGetId(['tenant_id' => $tenantId,
            'request_id' => $requestId, 'channel' => $channel, 'status' => 1, 'attempts' => 0,
            'available_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function attempt(int $tenantId, int $requestId, int $workId): array
    {
        return ['tenant_id' => $tenantId, 'request_id' => $requestId, 'work_id' => $workId,
            'action' => 1, 'outcome' => 1, 'created_at' => now()];
    }

    private function originalRequest(int $id): array
    {
        return (array) DB::table('review_delivery_requests')->where('id', $id)->first(self::ORIGINAL_COLUMNS);
    }
}

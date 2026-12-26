<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletReconciliationCaseRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletReportingServiceInterface;
use Modules\Wallet\App\Enums\WalletAdjustmentStatus;
use Tests\TestCase;

final class WalletReadRequestTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $buyer;

    private Currency $currency;

    private string $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true]);
        Queue::fake();
        $this->tenant = Tenant::factory()->create();
        $this->buyer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->currency = Currency::factory()->create();
        $id = app(WalletAccountServiceInterface::class)->resolveOrCreate($this->tenant->id, $this->buyer->id, $this->currency->id);
        $this->account = DB::table('wallet_accounts')->where('id', $id)->value('public_id');
    }

    public function test_authentication_takes_precedence_over_invalid_scope_or_pagination(): void
    {
        $this->getJson('/api/admin/v1/wallet/overview?tenantId[]=1')->assertUnauthorized();
        $this->getJson('/api/tenant/v1/wallet/accounts?perPage=0')->assertUnauthorized();
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/user/v1/wallet/accounts?page[]=1')->assertUnauthorized();
    }

    public function test_buyer_account_and_cashback_queries_are_scoped_and_validated(): void
    {
        $this->asBuyer($this->buyer);
        $this->getJson('/api/user/v1/wallet/accounts?currencyId=98765')->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson('/api/user/v1/wallet/accounts?currency_id='.$this->currency->id.'&tenant_id=98765&user_id=98765&per_page=20')
            ->assertOk()->assertJsonPath('data.items.0.public_id', $this->account)->assertJsonPath('data.pagination.per_page', 20);
        $this->invalid('user', 'accounts?status=123&currencyId[]=2&perPage=0', ['status', 'currency_id', 'per_page']);
        $this->invalid('user', 'cashback?page[]=1', ['page']);
    }

    public function test_buyer_ledger_checks_ownership_before_dates_or_pagination(): void
    {
        $path = "accounts/{$this->account}/ledger";
        $this->asBuyer(User::factory()->create(['tenant_id' => $this->tenant->id]));
        $this->getJson('/api/user/v1/wallet/'.$path.'?page[]=0')->assertNotFound();
        $this->asBuyer($this->buyer);
        $this->invalid('user', $path.'?dateFrom=2026-02-01&dateTo=2026-01-01&entryType=999&page=0', ['date_to', 'entry_type', 'page']);
        $this->invalid('user', $path.'?date_from=2026-02-30', ['date_from']);
        $this->getJson('/api/user/v1/wallet/'.$path.'?dateFrom=2026-01-01%2015:10:00&dateTo=2026-01-01&entryType=15')->assertOk();
        $this->invalid('user', $path.'?dateFrom=2026-01-01%2015:10:00&dateTo=2026-01-01%2015:09:00', ['date_to']);
        $this->getJson('/api/user/v1/wallet/'.$path.'?date_from=2026-01-01&date_to=2026-01-01&entry_type=1&page=2&per_page=22')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2)->assertJsonPath('data.pagination.per_page', 22);
    }

    public function test_staff_lists_preserve_store_scope_and_normalize_filters(): void
    {
        $url = "accounts/{$this->account}/ledger";
        $this->staff(Tenant::factory()->create());
        $this->getJson('/api/tenant/v1/wallet/'.$url.'?entryType[]=3')->assertNotFound();
        $this->staff($this->tenant);
        $this->invalid('tenant', $url.'?entryType[]=3&date_to[]=1', ['entry_type', 'date_to']);
        $this->invalid('tenant', 'accounts?search[]=x&status=-1', ['search', 'status']);
        $this->invalid('tenant', 'adjustments?direction=555&status[]=2', ['direction', 'status']);
        $this->invalid('tenant', 'reconciliation-cases?caseType=1000&severity=0', ['case_type', 'severity']);
        $this->getJson('/api/tenant/v1/wallet/accounts?tenant_id=12345&currencyId='.$this->currency->id.'&perPage=999')
            ->assertOk()->assertJsonPath('data.items.0.public_id', $this->account)->assertJsonPath('data.pagination.per_page', 100);
        $this->getJson('/api/tenant/v1/wallet/adjustments?direction=1&page=2&per_page=22')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.per_page', 22);
        $this->getJson('/api/tenant/v1/wallet/reconciliation-cases?caseType=1&page=2&per_page=22')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.per_page', 22);
    }

    public function test_tenant_accounts_and_email_lookup_follow_customer_membership(): void
    {
        $linked = User::factory()->create(['tenant_id' => null]);
        $unlinked = User::factory()->create(['tenant_id' => null]);
        DB::table('tenant_customers')->insert(['tenant_id' => $this->tenant->id, 'user_id' => $linked->id]);
        $accounts = app(WalletAccountServiceInterface::class);
        $id = $accounts->resolveOrCreate($this->tenant->id, $linked->id, $this->currency->id);
        $accounts->resolveOrCreate($this->tenant->id, $unlinked->id, $this->currency->id);
        $publicId = DB::table('wallet_accounts')->where('id', $id)->value('public_id');
        $this->staff($this->tenant);
        $url = '/api/tenant/v1/wallet/accounts';
        $this->getJson($url.'?search='.urlencode($linked->email))->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.user.email', $linked->email);
        $this->getJson($url.'/'.$publicId)->assertOk()->assertJsonPath('data.account.user.id', $linked->id);
        $this->getJson($url.'?search='.urlencode($unlinked->email))->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_adjustment_search_and_account_projection_are_scoped_and_exclude_private_evidence(): void
    {
        $other = Tenant::factory()->create();
        $foreignId = app(WalletAccountServiceInterface::class)->resolveOrCreate($other->id, $this->buyer->id, $this->currency->id);
        $localId = DB::table('wallet_accounts')->where('public_id', $this->account)->value('id');
        $this->freezeTime();
        foreach ([$localId, $foreignId] as $accountId) {
            DB::table('wallet_adjustment_requests')->insert([
                'public_id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id,
                'wallet_account_id' => $accountId,
                'currency_id' => $this->currency->id, 'amount' => '1.00', 'direction' => 1,
                'reason_code' => 'goodwill', 'note' => 'Test', 'requested_at' => now(),
                'idempotency_key' => (string) Str::uuid(), 'payload_hash' => str_repeat('b', 64),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->staff($this->tenant);
        $url = '/api/tenant/v1/wallet/adjustments';
        $this->getJson($url.'?search='.urlencode($this->buyer->email))->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.wallet_account.user.email', $this->buyer->email);
        $this->getJson($url)->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.wallet_account', null)
            ->assertJsonPath('data.items.0.wallet_account_id', null)
            ->assertJsonPath('data.items.1.wallet_account_id', $localId)
            ->assertJsonPath('data.items.1.wallet_account.public_id', $this->account)
            ->assertJsonMissingPath('data.items.1.wallet_account.user.phone')
            ->assertJsonMissingPath('data.items.1.wallet_account.balance')
            ->assertJsonMissingPath('data.items.1.payload_hash')
            ->assertJsonMissingPath('data.items.1.idempotency_key');
        $this->assertSame($foreignId, DB::table('wallet_adjustment_requests')->orderByDesc('id')->value('wallet_account_id'));
    }

    public function test_case_pages_are_stable_and_never_link_accounts_across_store_boundaries(): void
    {
        $this->freezeTime();
        $accountId = DB::table('wallet_accounts')->where('public_id', $this->account)->value('id');
        $foreign = Tenant::factory()->create();
        $ids = [];
        foreach ([$this->tenant->id, $this->tenant->id, $foreign->id] as $index => $tenantId) {
            $ids[] = $publicId = (string) Str::uuid();
            DB::table('wallet_reconciliation_cases')->insert([
                'public_id' => $publicId, 'tenant_id' => $tenantId, 'wallet_account_id' => $accountId,
                'case_type' => 1, 'severity' => 1, 'status' => 1, 'deduplication_key' => 'test-'.$index,
                'evidence' => '{}', 'detected_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $reports = app(WalletReportingServiceInterface::class);
        foreach ([1, 2] as $page) {
            $filters = ['tenant_id' => $foreign->id, 'page' => $page, 'per_page' => 1];
            $tenant = $reports->listCases($this->tenant->id, $filters);
            $this->assertSame(2, $tenant['pagination']['total']);
            $this->assertSame($ids[2 - $page], $tenant['items'][0]->public_id);
            $this->assertSame($this->account, $tenant['items'][0]->account_public_id);
        }

        $platform = $reports->platformCases(['tenant_id' => $foreign->id]);
        $this->assertSame(1, $platform['pagination']['total']);
        $this->assertSame($ids[2], $platform['items'][0]->public_id);
        $this->assertNull($platform['items'][0]->account_public_id);
        $this->assertNull($platform['items'][0]->wallet_account_id);
        $items = $reports->listCases($foreign->id)['items'];
        $this->assertNull($items[0]->wallet_account_id);
        $this->assertNull($items[0]->account_public_id);
        $this->assertNull($reports->showCase($foreign->id, $ids[2])['case']['wallet_account_id']);
        $this->assertSame(0, $reports->platformCases(['tenant_id' => $foreign->id, 'search' => $this->buyer->email])['pagination']['total']);
        $this->assertSame(2, $reports->platformCases(['tenant_id' => $this->tenant->id, 'search' => $this->buyer->email])['pagination']['total']);
        $this->assertSame($accountId, DB::table('wallet_reconciliation_cases')->where('public_id', $ids[2])->value('wallet_account_id'));
    }

    public function test_compensation_history_uses_one_adjustment_lookup_for_the_whole_timeline(): void
    {
        $caseId = DB::table('wallet_reconciliation_cases')->insertGetId([
            'public_id' => $id = (string) Str::uuid(), 'tenant_id' => $this->tenant->id,
            'wallet_account_id' => DB::table('wallet_accounts')->where('public_id', $this->account)->value('id'),
            'case_type' => 1, 'severity' => 1, 'status' => 1, 'deduplication_key' => 'timeline',
            'evidence' => '{}', 'detected_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $visible = (string) Str::uuid();
        $hidden = (string) Str::uuid();
        foreach ([$visible => $this->tenant->id, $hidden => Tenant::factory()->create()->id] as $adjustment => $tenantId) {
            DB::table('wallet_adjustment_requests')->insert([
                'public_id' => $adjustment, 'tenant_id' => $tenantId,
                'wallet_account_id' => DB::table('wallet_accounts')->where('public_id', $this->account)->value('id'),
                'currency_id' => $this->currency->id, 'amount' => '1.00', 'direction' => 1,
                'reason_code' => 'goodwill', 'note' => 'Test', 'requested_at' => now(),
                'idempotency_key' => $adjustment, 'payload_hash' => str_repeat('b', 64),
            ]);
        }
        foreach ([$hidden, $visible, (string) Str::uuid(), $visible] as $reference) {
            DB::table('wallet_reconciliation_case_events')->insert([
                'tenant_id' => $this->tenant->id, 'case_id' => $caseId,
                'action' => 'compensation-request', 'created_at' => now(),
                'evidence' => json_encode(['adjustment_public_id' => $reference]),
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $timeline = app(WalletReportingServiceInterface::class)->showCase($this->tenant->id, $id)['case']['events'];
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $cases = app(WalletReconciliationCaseRepositoryInterface::class);
        $this->assertTrue($cases->hasBlockingCompensation($this->tenant->id, $caseId));
        DB::table('wallet_adjustment_requests')->where('public_id', $visible)
            ->update(['status' => WalletAdjustmentStatus::REJECTED->value]);
        $this->assertFalse($cases->hasBlockingCompensation($this->tenant->id, $caseId));
        $this->assertCount(4, $timeline);
        $this->assertSame([null, $visible, null, $visible], $timeline->pluck('adjustment.public_id')->all());
        $this->assertStringNotContainsString($hidden, $timeline->toJson());
        $this->assertSame($visible, $timeline->last()->evidence['adjustment_public_id']);
        $this->assertStringContainsString($hidden, DB::table('wallet_reconciliation_case_events')
            ->where('case_id', $caseId)->orderBy('id')->value('evidence'));
        $this->assertCount(1, array_filter($queries, static fn (array $entry): bool => str_contains($entry['query'], 'wallet_adjustment_requests')));
    }

    public function test_platform_filters_do_not_coerce_invalid_tenant_ids_to_global_scope(): void
    {
        $this->admin();
        $this->getJson('/api/admin/v1/wallet/overview')->assertOk()->assertJsonPath('data.total_accounts', 1);
        $this->getJson('/api/admin/v1/wallet/overview?tenantId=999')->assertOk()->assertJsonPath('data.total_accounts', 0);
        foreach (['tenantId=invalid', 'tenant_id=0', 'tenantId[]=2', 'tenantId=1&tenant_id=2', 'tenant_id='] as $query) {
            $this->invalid('admin', 'overview?'.$query, ['tenant_id']);
        }
        $this->invalid('admin', 'overview/insights?tenantId[]=1', ['tenant_id']);
        $this->invalid('admin', 'reconciliation-cases?caseType=900&status=0&search[]=bad', ['case_type', 'status', 'search']);
        $this->getJson('/api/admin/v1/wallet/reconciliation-cases?tenant_id=1&case_type=1&page=2&per_page=22')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2)->assertJsonPath('data.pagination.per_page', 22);
    }

    public function test_reconciliation_findings_are_validated_only_after_the_scoped_run_is_resolved(): void
    {
        $this->staff($this->tenant);
        $run = app(WalletReportingServiceInterface::class)->startRun($this->tenant->id, (string) Str::uuid())['run'];
        $path = 'reconciliation-runs/'.$run->public_id;
        $this->staff(Tenant::factory()->create());
        $this->getJson('/api/tenant/v1/wallet/'.$path.'?findings_page[]=1')->assertNotFound();
        $this->staff($this->tenant);
        $this->invalid('tenant', $path.'?findings_page[]=1', ['findings_page']);
        $this->invalid('tenant', 'reconciliation-runs?page=0', ['page']);
        $this->getJson('/api/tenant/v1/wallet/'.$path.'?findingsPage=2')->assertOk()->assertJsonPath('data.run.public_id', $run->public_id);
        $this->admin();
        $this->getJson('/api/admin/v1/wallet/'.$path.'?tenantId=999&findings_page=0')->assertNotFound();
        $this->invalid('admin', $path.'?tenant_id='.$this->tenant->id.'&findingsPage=0', ['findings_page']);
        $this->invalid('admin', 'reconciliation-runs?page[]=3', ['page']);
        $this->getJson('/api/admin/v1/wallet/reconciliation-runs?tenantId='.$this->tenant->id.'&page=2')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2)->assertJsonPath('data.pagination.per_page', 25);
    }

    private function invalid(string $surface, string $path, array $fields): void
    {
        $this->getJson("/api/$surface/v1/wallet/$path")->assertUnprocessable()
            ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422)->assertJsonValidationErrors($fields);
    }

    private function asBuyer(User $user): void
    {
        $this->actingAs($user, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
    }

    private function staff(Tenant $tenant): void
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]), 'tenant-api');
    }

    private function admin(): void
    {
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => ['wallet.overview.show', 'wallet.reconciliation.show']]);
        $this->actingAs(Admin::create([
            'name' => 'Wallet Admin', 'username' => 'wallet_test', 'email' => 'wallet@example.test',
            'phone' => '3100000001', 'password' => 'secret', 'role_id' => $role->id, 'is_active' => 1,
        ]), 'admin-api');
    }
}
